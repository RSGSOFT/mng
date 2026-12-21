<?php

namespace Tests\Feature\Orders;

use App\Actions\Accounting\AllocatePayment;
use App\Actions\Accounting\IssueInvoice;
use App\Actions\Accounting\RecordPayment;
use App\Actions\Customers\ManagePortalAccess;
use App\Actions\Offers\AcceptOffer;
use App\Actions\Offers\SendOffer;
use App\Actions\OrderAmendments\ManageOrderAmendment;
use App\Actions\OrderAmendments\TransitionOrderAmendment;
use App\Enums\SaleType;
use App\Enums\SelectionChannel;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\OnecOutboxEvent;
use App\Models\Order;
use App\Models\User;
use App\Services\Agreements\AgreementVariables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/**
 * Spec 06 section 32.2: after an amendment the documents and the customer-facing views show the
 * quantity still bought (ordered − cancelled) with the recalculated amounts; lines removed
 * entirely are left out (proforma, sales receipt, the `invoice.issued` payload, portal, order print).
 */
class AmendedOrderDocumentsTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    private User $rep;

    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->setUpCompany();
        $this->rep = User::factory()->operator()->create();
        $this->accountant = User::factory()->accountant()->create();
    }

    /** Pump × 10 closed short by 3, Valve × 4 removed. */
    private function amendedOrder(?Customer $customer = null): Order
    {
        $offer = $this->draftOffer($this->rep, $customer);
        $this->addLine($offer, $this->pricedItem('1000.00', ['name' => 'Pump']), '10');
        $this->addLine($offer, $this->pricedItem('500.00', ['name' => 'Valve']), '4');
        app(SendOffer::class)->handle($offer->fresh(), $this->rep, SelectionChannel::Email);
        app(AcceptOffer::class)->handle($offer->fresh(), $this->rep, SelectionChannel::Email, 'mail');
        $order = Order::query()->where('offer_id', $offer->id)->firstOrFail();
        [$pump, $valve] = $order->lines()->orderBy('position')->get()->all();

        $manage = app(ManageOrderAmendment::class);
        $amendment = $manage->start($order, $this->rep, 'Customer asked');
        $manage->addChange($amendment, ['type' => 'close_short', 'order_line_id' => $pump->id, 'quantity' => '3']);
        $manage->addChange($amendment->fresh(), ['type' => 'remove_line', 'order_line_id' => $valve->id]);
        app(TransitionOrderAmendment::class)->submit($amendment->fresh(), $this->rep);

        return $order->fresh();
    }

    private function assertRemainingLinesOnly(Order $order, Invoice $invoice): void
    {
        $line = $invoice->lines()->sole();
        $this->assertSame('Pump', $line->name);
        $this->assertSame('7.000', (string) $line->quantity);
        $this->assertSame($order->lines()->where('name', 'Pump')->sole()->line_gross_minor, $line->line_gross_minor);
        $this->assertSame($order->gross_minor, $invoice->gross_minor, 'The document total equals the amended order total.');
        $this->assertSame((int) $invoice->lines()->sum('line_gross_minor'), $invoice->gross_minor);

        $payload = OnecOutboxEvent::query()->where('event_type', 'invoice.issued')->where('aggregate_id', $invoice->id)->sole()->payload;
        $this->assertCount(1, $payload['lines']);
        $this->assertSame('7.000', $payload['lines'][0]['quantity']);
    }

    public function test_the_proforma_and_its_1c_payload_carry_the_remaining_quantities(): void
    {
        $order = $this->amendedOrder();
        $this->assertSame('10.000', (string) $order->lines()->where('name', 'Pump')->sole()->quantity, 'The staff order keeps the ordered quantity.');

        $proforma = app(IssueInvoice::class)->proforma($order, $this->accountant, [], true);

        $this->assertRemainingLinesOnly($order, $proforma);
        $this->actingAs($this->accountant)->get(route('invoices.print', ['invoice' => $proforma, 'lang' => 'en']))
            ->assertOk()->assertSee('Pump')->assertDontSee('Valve');
    }

    public function test_the_sales_receipt_carries_the_remaining_quantities(): void
    {
        $customer = Customer::factory()->ownedBy($this->rep)->create(['currency' => 'UZS', 'sale_type' => SaleType::Retail]);
        $order = $this->amendedOrder($customer);
        $payment = app(RecordPayment::class)->handle(['customer_id' => $order->customer_id, 'amount_minor' => $order->gross_minor, 'currency' => 'UZS', 'paid_on' => now()->toDateString(), 'method' => 'cash', 'payer_name' => 'Buyer'], $this->accountant);
        app(AllocatePayment::class)->handle($payment, $order, $order->gross_minor, $this->accountant);

        $receipt = app(IssueInvoice::class)->salesReceipt($order->fresh(), $this->accountant);

        $this->assertRemainingLinesOnly($order->fresh(), $receipt);
        $this->actingAs($this->accountant)->get(route('invoices.print', ['invoice' => $receipt, 'lang' => 'en']))
            ->assertOk()->assertSee('Pump')->assertDontSee('Valve');
    }

    public function test_the_order_print_and_the_agreement_lines_table_show_the_remaining_quantities(): void
    {
        $order = $this->amendedOrder($this->agreementReadyCustomer($this->rep));

        $this->actingAs($this->rep)->get(route('orders.print', ['order' => $order, 'lang' => 'en']))->assertOk()
            ->assertSee('Pump')->assertDontSee('Valve');

        // The lines table of an agreement or addendum for the order.
        $rows = (fn (Order $order): array => $this->order($order))->call(app(AgreementVariables::class), $order)['order.lines_table']['rows'];
        $this->assertCount(1, $rows);
        $this->assertSame(['Pump', '7.000'], [$rows[0]['name'], $rows[0]['quantity']]);
    }

    public function test_the_portal_order_page_shows_the_remaining_quantities(): void
    {
        $customer = $this->agreementReadyCustomer($this->rep);
        $order = $this->amendedOrder($customer);
        $access = app(ManagePortalAccess::class);
        $access->configure($customer, true, null);
        $buyer = $access->grant($customer->fresh(), 'buy@buyer.uz', 'Buyer', ['buyer'], null, null, $this->rep);
        $unit = $order->lines()->where('name', 'Pump')->sole()->unit_name;

        $this->actingAs($buyer->user->fresh(), 'portal');
        $this->get(route('portal.orders.show', $order))->assertOk()
            ->assertSee('Pump')->assertSee('7 '.$unit)
            ->assertDontSee('10 '.$unit)->assertDontSee('Valve');
    }
}
