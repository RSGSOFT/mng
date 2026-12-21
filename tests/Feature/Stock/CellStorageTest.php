<?php

namespace Tests\Feature\Stock;

use App\Actions\Stock\AddReceiptSerials;
use App\Actions\Stock\ClaimSerials;
use App\Actions\Stock\ManageDeliveryNote;
use App\Actions\Stock\ManageGoodsReceipt;
use App\Actions\Stock\PostDeliveryNote;
use App\Actions\Stock\PostGoodsReceipt;
use App\Actions\Stock\TransitionGoodsReceipt;
use App\Enums\GoodsReceiptStatus;
use App\Enums\SerialStatus;
use App\Livewire\Stock\DeliveryShow;
use App\Livewire\Stock\GoodsReceiptShow;
use App\Models\CellMovement;
use App\Models\Item;
use App\Models\ItemSerial;
use App\Models\ItemStock;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseCell;
use App\Services\Stock\CellStorage;
use App\Services\Stock\Exceptions\StockActionException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsStock;
use Tests\TestCase;

/**
 * Spec 06 section 33: cells inside a warehouse. 1C owns the totals; the CRM records the cell of
 * every serialized unit and the quantity per cell of other items.
 */
class CellStorageTest extends TestCase
{
    use BuildsStock, RefreshDatabase;

    private User $stock;

    private Warehouse $main;

    private WarehouseCell $cell;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = User::factory()->warehouseOperator()->create();
        $this->main = Warehouse::factory()->create(['name' => 'Main']);
        $this->cell = WarehouseCell::factory()->create(['warehouse_id' => $this->main->id, 'code' => 'A-01-01']);
    }

    public function test_a_receipt_puts_serialized_units_into_the_cell_chosen_on_the_line(): void
    {
        $item = $this->serializedItem($this->main);
        $receipt = $this->receiptFromOneC($this->main, [[$item, '2']]);
        $transition = app(TransitionGoodsReceipt::class);
        $transition->handle($receipt, GoodsReceiptStatus::InProgress, $this->stock);
        $line = $receipt->lines()->sole();
        app(AddReceiptSerials::class)->handle($line, ['CELL001', 'CELL002'], $this->stock);

        Livewire::actingAs($this->stock)->test(GoodsReceiptShow::class, ['receipt' => $receipt->fresh()])
            ->assertSeeHtml('data-line-cell')
            ->set('edits.'.$line->id.'.cell_id', (string) $this->cell->id)
            ->call('saveLine', $line->id)
            ->assertHasNoErrors();
        $this->assertSame($this->cell->id, $line->fresh()->cell_id);

        $transition->handle($receipt->fresh(), GoodsReceiptStatus::Checked, $this->stock);
        app(PostGoodsReceipt::class)->handle($receipt->fresh(), $this->stock);

        $this->assertSame([$this->cell->id, $this->cell->id], ItemSerial::query()->orderBy('id')->pluck('cell_id')->all());
        $this->assertSame(2, CellMovement::query()->where('to_cell_id', $this->cell->id)->where('reason', CellMovement::PLACED)->whereNotNull('item_serial_id')->count());
    }

    public function test_a_receipt_line_refuses_a_cell_of_another_warehouse(): void
    {
        $item = $this->serializedItem($this->main);
        $receipt = $this->receiptFromOneC($this->main, [[$item, '1']]);
        app(TransitionGoodsReceipt::class)->handle($receipt, GoodsReceiptStatus::InProgress, $this->stock);
        $foreign = WarehouseCell::factory()->create();

        try {
            app(ManageGoodsReceipt::class)->updateLine($receipt->lines()->sole(), ['cell_id' => $foreign->id]);
            $this->fail('A cell of another warehouse is refused.');
        } catch (StockActionException $exception) {
            $this->assertSame('cell_not_found', $exception->key);
        }
    }

    public function test_a_receipt_puts_the_undamaged_quantity_of_a_plain_item_into_the_cell(): void
    {
        $plain = $this->plainItem('100');
        $receipt = $this->receiptFromOneC($this->main, [[$plain, '10']]);
        $transition = app(TransitionGoodsReceipt::class);
        $transition->handle($receipt, GoodsReceiptStatus::InProgress, $this->stock);
        app(ManageGoodsReceipt::class)->updateLine($receipt->lines()->sole(), ['received_qty' => '10', 'damaged_qty' => '2', 'note' => 'Two boxes crushed', 'cell_id' => $this->cell->id]);
        $transition->handle($receipt->fresh(), GoodsReceiptStatus::Checked, $this->stock);
        app(PostGoodsReceipt::class)->handle($receipt->fresh(), $this->stock);

        $this->assertSame('8.000', app(CellStorage::class)->quantityIn($this->cell, $plain->id));
        $this->assertSame([['A-01-01', '8']], array_map(fn (array $place): array => [$place['cell']->code, $place['quantity']], app(CellStorage::class)->cellsWith($this->main->id, $plain)));
    }

    public function test_a_sold_unit_leaves_its_cell(): void
    {
        $rep = User::factory()->operator()->create();
        $item = $this->serializedItem($this->main);
        $this->receiveSerials($this->stock, $this->main, $item, ['SOLD01', 'KEEP01']);
        $storage = app(CellStorage::class);

        foreach (ItemSerial::query()->get() as $serial) {
            $storage->placeSerial($serial, $this->cell, $this->stock);
        }

        $order = $this->orderInFulfilment($rep, $item, '1');
        $delivery = app(ManageDeliveryNote::class)->create($order, $rep, $this->main->id);

        Livewire::actingAs($this->stock)->test(DeliveryShow::class, ['delivery' => $delivery])
            ->assertSeeHtml('data-line-cells')
            ->assertSee('A-01-01');

        app(ClaimSerials::class)->handle($delivery->lines()->sole(), ['SOLD01'], $this->stock);
        $this->assertSame($this->cell->id, ItemSerial::query()->where('serial_normalized', 'SOLD01')->value('cell_id'), 'A reserved unit still lies in its cell.');
        $this->packAndPost($delivery->fresh(), $this->stock);

        $sold = ItemSerial::query()->where('serial_normalized', 'SOLD01')->sole();
        $this->assertSame([SerialStatus::Sold, null], [$sold->status, $sold->cell_id]);
        $this->assertSame($this->cell->id, ItemSerial::query()->where('serial_normalized', 'KEEP01')->value('cell_id'));
        $this->assertTrue(CellMovement::query()->where('item_serial_id', $sold->id)->where('from_cell_id', $this->cell->id)->whereNull('to_cell_id')->where('reason', CellMovement::REMOVED)->exists());
    }

    public function test_a_plain_delivery_line_is_picked_from_a_cell_and_a_short_cell_blocks_posting(): void
    {
        $rep = User::factory()->operator()->create();
        $plain = $this->plainItem('100');
        $storage = app(CellStorage::class);
        $storage->addQuantity($this->cell, $plain, '5', $this->stock);

        $order = $this->orderInFulfilment($rep, $plain, '6');
        $notes = app(ManageDeliveryNote::class);
        $delivery = $notes->create($order, $rep, $this->main->id);
        $line = $delivery->lines()->sole();

        Livewire::actingAs($this->stock)->test(DeliveryShow::class, ['delivery' => $delivery])
            ->assertSeeHtml('data-pick-cell')
            ->set('pickCells.'.$line->id, (string) $this->cell->id)
            ->call('saveQuantity', $line->id);
        $this->assertSame($this->cell->id, $line->fresh()->cell_id);

        try {
            $this->packAndPost($delivery->fresh(), $this->stock);
            $this->fail('The cell holds 5, the line asks for 6.');
        } catch (StockActionException $exception) {
            $this->assertSame('cell_short', $exception->key);
        }

        $this->assertSame('5.000', $storage->quantityIn($this->cell, $plain->id), 'A refused posting changes nothing.');
        $storage->addQuantity($this->cell, $plain, '3', $this->stock);
        app(PostDeliveryNote::class)->handle($delivery->fresh(), $this->stock);

        $this->assertSame('2.000', $storage->quantityIn($this->cell, $plain->id));
        $this->assertTrue(CellMovement::query()->where('from_cell_id', $this->cell->id)->where('reason', CellMovement::PICKED)->where('quantity', '6')->exists());
    }

    public function test_moves_stay_inside_one_warehouse_and_never_go_below_zero(): void
    {
        $storage = app(CellStorage::class);
        $plain = $this->plainItem('20');
        $second = WarehouseCell::factory()->create(['warehouse_id' => $this->main->id, 'code' => 'B-02']);
        $foreign = WarehouseCell::factory()->create();
        $off = WarehouseCell::factory()->inactive()->create(['warehouse_id' => $this->main->id]);

        $storage->addQuantity($this->cell, $plain, '4', $this->stock);
        $storage->moveQuantity($this->cell, $second, $plain, '1.5', $this->stock);
        $this->assertSame(['2.500', '1.500'], [$storage->quantityIn($this->cell, $plain->id), $storage->quantityIn($second, $plain->id)]);

        foreach ([[fn () => $storage->moveQuantity($this->cell, $second, $plain, '3', $this->stock), 'cell_short'],
            [fn () => $storage->moveQuantity($this->cell, $foreign, $plain, '1', $this->stock), 'cell_other_warehouse'],
            [fn () => $storage->moveQuantity($this->cell, $off, $plain, '1', $this->stock), 'cell_inactive'],
            [fn () => $storage->moveQuantity($this->cell, $this->cell, $plain, '1', $this->stock), 'cell_same'],
            [fn () => $storage->addQuantity($this->cell, $plain, '0', $this->stock), 'quantity_invalid']] as [$action, $key]) {
            try {
                $action();
                $this->fail('Expected '.$key);
            } catch (StockActionException $exception) {
                $this->assertSame($key, $exception->key);
            }
        }

        $item = $this->serializedItem($this->main);
        $this->receiveSerials($this->stock, $this->main, $item, ['MOVE01']);
        $serial = ItemSerial::query()->sole();

        try {
            $storage->placeSerial($serial, $foreign, $this->stock);
            $this->fail('A unit cannot lie in a cell of another warehouse.');
        } catch (StockActionException $exception) {
            $this->assertSame('cell_other_warehouse', $exception->key);
        }

        $storage->placeSerial($serial, $this->cell, $this->stock);
        $storage->placeSerial($serial->fresh(), $second, $this->stock);
        $this->assertSame($second->id, $serial->fresh()->cell_id);
        $this->assertSame(2, CellMovement::query()->where('item_serial_id', $serial->id)->count());
    }

    public function test_the_unplaced_list_compares_cells_with_the_stock_on_hand(): void
    {
        $storage = app(CellStorage::class);
        $plain = $this->plainItem('20', ['name' => 'Paper roll']);
        $item = $this->serializedItem($this->main, '2', ['name' => 'Scale']);
        $this->receiveSerials($this->stock, $this->main, $item, ['UNP01', 'UNP02']);
        $storage->addQuantity($this->cell, $plain, '12', $this->stock);
        $storage->placeSerial(ItemSerial::query()->where('serial_normalized', 'UNP01')->sole(), $this->cell, $this->stock);

        $rows = collect($storage->unplaced($this->main->id))->mapWithKeys(fn (array $row): array => [$row['item']->name => [$row['on_hand'], $row['in_cells'], $row['unplaced']]])->all();

        $this->assertSame(['Paper roll' => ['20', '12', '8'], 'Scale' => ['2', '1', '1']], $rows);

        $created = $storage->createCells($this->main, ['a-01 -01', ' c-07 ', 'bad code!', 'C-07'], $this->stock);
        $this->assertSame([['C-07'], ['A-01-01', 'C-07'], ['bad code!']], [$created['created'], $created['existing'], $created['invalid']]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function plainItem(string $stock, array $attributes = []): Item
    {
        $item = Item::factory()->priced('1000.00')->create(['tax_rate_bp' => 1200, 'is_serialized' => false, ...$attributes]);
        ItemStock::factory()->create(['item_id' => $item->id, 'warehouse_id' => $this->main->id, 'quantity' => $stock, 'reserved' => '0']);

        return $item;
    }
}
