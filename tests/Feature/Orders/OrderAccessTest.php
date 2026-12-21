<?php

namespace Tests\Feature\Orders;

use App\Enums\AgreementStatus;
use App\Enums\UserRole;
use App\Livewire\Agreements\Index as AgreementIndex;
use App\Livewire\Orders\Index as OrderIndex;
use App\Livewire\Orders\Show as OrderShow;
use App\Models\Agreement;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/**
 * Spec 06 4.2/4.3 matrix (AC-39 subset for orders and agreements), IDOR on routes and prints,
 * order print in uz/ru/en (AC-43).
 */
class OrderAccessTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool, 3: bool, 4: bool}>
     */
    public static function roles(): array
    {
        // role => [sees others' orders, may confirm others', may prepare agreements, may approve agreements, may confirm signatures]
        return [
            'operator' => ['operator', true, true, false, false],
            'manager' => ['manager', true, true, true, true],
            'accountant' => ['accountant', true, false, false, true],
            'financist' => ['financist', true, false, true, true],
            'director' => ['director', true, false, false, false],
            'admin' => ['admin', true, false, false, false],
            'cashier' => ['cashier', false, false, false, false],
        ];
    }

    #[DataProvider('roles')]
    public function test_role_matrix(string $role, bool $seesOthers, bool $confirmsOthers, bool $prepares, bool $confirmsSigned): void
    {
        $user = User::factory()->role(UserRole::from($role))->create();
        $order = Order::factory()->create();
        $agreement = Agreement::factory()->status(AgreementStatus::SentForSignature)->create(['customer_id' => $order->customer_id]);

        $this->assertSame($seesOthers, $user->can('view', $order));
        $this->assertSame($confirmsOthers, $user->can('confirm', $order));
        $this->assertSame($seesOthers, $user->can('view', $agreement));
        $this->assertSame($prepares || $role === 'accountant' || $role === 'financist', $user->can('create', Agreement::class));
        $this->assertSame($confirmsSigned, $user->can('confirmSigned', $agreement));
        // Operators and managers may enter manual orders; nobody else.
        $this->assertSame(in_array($role, ['operator', 'manager'], true), $user->can('create', Order::class));
        $this->assertFalse($user->can('delete', $order));
    }

    public function test_operators_see_every_order_and_people_without_the_right_get_403(): void
    {
        $operator = User::factory()->operator()->create();
        $mine = Order::factory()->ownedBy($operator)->create();
        $other = Order::factory()->create();

        Livewire::actingAs($operator)->test(OrderIndex::class)->assertSee($mine->number)->assertSee($other->number);
        $this->actingAs($operator)->get(route('orders.show', $other))->assertOk();

        $cashier = User::factory()->cashier()->create();
        $this->actingAs($cashier)->get(route('orders.show', $other))->assertForbidden();
        $this->actingAs($cashier)->get(route('orders.print', $other))->assertForbidden();

        $logistics = User::factory()->exportManager()->create();
        $this->assertTrue($logistics->can('view', $other));
        $this->assertFalse($logistics->can('confirm', $other));
    }

    /** The manager decides, the operator does the routine work. */
    public function test_only_deciding_roles_cancel_an_order(): void
    {
        $order = Order::factory()->create();

        $this->assertTrue(User::factory()->manager()->create()->can('cancel', $order));
        $this->assertTrue(User::factory()->director()->create()->can('cancel', $order));
        $this->assertFalse(User::factory()->operator()->create()->can('cancel', $order));
        $this->assertFalse(User::factory()->admin()->create()->can('cancel', $order));
    }

    public function test_agreements_need_the_right(): void
    {
        $agreement = Agreement::factory()->create();

        Livewire::actingAs(User::factory()->operator()->create())->test(AgreementIndex::class)->assertSee($agreement->number);
        $cashier = User::factory()->cashier()->create();
        $this->actingAs($cashier)->get(route('agreements.show', $agreement))->assertForbidden();
        $this->actingAs($cashier)->get(route('agreements.print', $agreement))->assertForbidden();
    }

    public function test_order_prints_in_every_language(): void
    {
        $rep = User::factory()->operator()->create();
        ['order' => $order] = $this->acceptedFixtureOrder($rep);

        foreach (['uz' => 'Buyurtma tasdig‘i', 'ru' => 'Подтверждение заказа', 'en' => 'Order confirmation'] as $lang => $title) {
            $this->actingAs($rep)->get(route('orders.print', ['order' => $order, 'lang' => $lang]))
                ->assertOk()
                ->assertSee($title)
                ->assertSee('2C')
                ->assertSee('data-amount-in-words', false)
                ->assertDontSee('documents.', false);
        }
    }

    public function test_order_screen_renders_for_an_accountant_with_codes(): void
    {
        $rep = User::factory()->operator()->create();
        ['order' => $order] = $this->acceptedFixtureOrder($rep);
        $accountant = User::factory()->accountant()->create();

        Livewire::actingAs($accountant)->test(OrderShow::class, ['order' => $order])
            ->assertSee($order->number)
            ->assertDontSee('data-action="confirm"', false)
            ->set('showCodes', true)
            ->assertSee(__('orders.lines.class_code'))
            ->set('tab', 'agreement')
            ->assertSet('tab', 'other')
            ->assertSee('data-agreement-tab', false)
            ->assertSee(__('orders.history.from_offer', ['value' => $order->offer->displayNumber()]));
    }

    /** Standard document tabs (2026-10-20): summary above, Header | Items | Other. */
    public function test_order_detail_has_header_items_and_other_tabs(): void
    {
        $rep = User::factory()->operator()->create();
        ['order' => $order] = $this->acceptedFixtureOrder($rep);

        Livewire::actingAs($rep)->test(OrderShow::class, ['order' => $order])
            ->assertSet('tab', 'items')
            ->assertSeeHtml('data-document-summary')
            ->assertSeeHtml('data-order-flow')
            ->assertSeeHtml('data-order-lines')
            ->assertSeeHtml('data-tab-count')
            ->assertDontSeeHtml('data-order-header')
            ->set('tab', 'header')
            ->assertSeeHtml('data-order-header')
            ->assertSeeHtml('data-order-source')
            ->assertDontSeeHtml('data-order-lines')
            ->set('tab', 'other')
            ->assertSeeHtml('data-deliveries-tab')
            ->assertSeeHtml('data-agreement-tab')
            ->assertSeeHtml('data-timeline');

        foreach (['lines' => 'items', 'payments' => 'other', 'deliveries' => 'other', 'timeline' => 'other', 'x' => 'items'] as $old => $new) {
            Livewire::actingAs($rep)->withQueryParams(['tab' => $old])->test(OrderShow::class, ['order' => $order])->assertSet('tab', $new);
        }
    }
}
