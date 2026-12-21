<?php

namespace Tests\Feature\Stock;

use App\Actions\Stock\AddReceiptSerials;
use App\Actions\Stock\TransitionGoodsReceipt;
use App\Enums\GoodsReceiptStatus;
use App\Livewire\Stock\GoodsReceipts;
use App\Models\ItemSerial;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsStock;
use Tests\TestCase;

/**
 * Warehouse screens, navigation and template download (Spec 06 21.10).
 */
class StockScreensTest extends TestCase
{
    use BuildsStock, RefreshDatabase;

    public function test_stock_manager_screens_render_and_create_a_receipt(): void
    {
        $stock = User::factory()->warehouseOperator()->create();
        $warehouse = Warehouse::factory()->create();
        $item = $this->serializedItem($warehouse);
        $this->receiveSerials($stock, $warehouse, $item, ['SCR0001']);
        $serial = ItemSerial::query()->sole();

        foreach (['goods-receipts.index', 'delivery-notes.index', 'serials.index', 'stock.reconciliation'] as $route) {
            $this->actingAs($stock)->get(route($route))->assertOk();
        }

        $this->actingAs($stock)->get(route('serials.show', $serial))->assertOk()->assertSee('SCR0001')->assertSee(__('stock.events.registered'));
        $this->actingAs($stock)->get(route('serials.index', ['search' => 'scr']))->assertOk()->assertSee('SCR0001');
        $this->actingAs($stock)->get(route('stock.serial-template'))->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->actingAs($stock)->get(route('dashboard'))->assertSee(__('nav.goods_receipts'))->assertSee(__('nav.serials'))->assertDontSee(__('nav.payments'));

        Livewire::actingAs($stock)->test(GoodsReceipts::class)
            ->set('creating', true)
            ->set('form.source_type', 'opening_balance')
            ->set('form.warehouse_id', (string) $warehouse->id)
            ->call('create')
            ->assertRedirect();
    }

    public function test_a_partly_confirmed_receipt_stays_open_and_shows_its_progress(): void
    {
        $stock = User::factory()->warehouseOperator()->create();
        $warehouse = Warehouse::factory()->create();
        $item = $this->serializedItem($warehouse);
        $receipt = $this->receiptFromOneC($warehouse, [[$item, '300']]);
        app(TransitionGoodsReceipt::class)->handle($receipt, GoodsReceiptStatus::InProgress, $stock);
        app(AddReceiptSerials::class)->handle($receipt->lines()->firstOrFail(), ['SC0001', 'SC0002', 'SC0003'], $stock);
        $posted = $this->receiveSerials($stock, $warehouse, $item, ['DONE001']);

        $this->assertSame(GoodsReceiptStatus::InProgress, $receipt->fresh()->status);

        Livewire::actingAs($stock)->test(GoodsReceipts::class)
            ->set('open', true)
            ->assertSee($receipt->number)
            ->assertDontSee($posted->number)
            ->assertSeeInOrder(['3', '/ 300', __('stock.receipts.progress_left', ['count' => '297'])]);

        $this->actingAs($stock)->get(route('dashboard'))
            ->assertSee(__('dashboard.tiles.receipt_units_left', ['count' => '297']))
            ->assertSee(route('goods-receipts.index', ['open' => 1]), false);
    }

    public function test_operators_see_serials_but_not_goods_receipts(): void
    {
        $rep = User::factory()->operator()->create();
        $stock = User::factory()->warehouseOperator()->create();
        $warehouse = Warehouse::factory()->create();
        $item = $this->serializedItem($warehouse);
        $this->receiveSerials($stock, $warehouse, $item, ['VIS0001']);
        $serial = ItemSerial::query()->sole();

        $this->actingAs($rep)->get(route('serials.show', $serial))->assertOk();
        $this->actingAs(User::factory()->cashier()->create())->get(route('serials.show', $serial))->assertForbidden();
        $this->actingAs($rep)->get(route('goods-receipts.index'))->assertForbidden();
        // Admins open the Catalogue serial list (they may see everything).
        $this->actingAs(User::factory()->admin()->create())->get(route('serials.index'))->assertOk();
    }
}
