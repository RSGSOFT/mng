<?php

namespace Tests\Feature\Stock;

use App\Livewire\Stock\CellMove;
use App\Livewire\Stock\Cells;
use App\Models\CellMovement;
use App\Models\CellStock;
use App\Models\Item;
use App\Models\ItemSerial;
use App\Models\ItemStock;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseCell;
use App\Services\Stock\CellStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsStock;
use Tests\TestCase;

/**
 * Warehouse cell screens (Spec 06 section 33): cell list, cell page, scanner moves and cell labels.
 */
class CellScreensTest extends TestCase
{
    use BuildsStock, RefreshDatabase;

    public function test_stock_manager_opens_the_cell_screens_and_sees_them_in_the_menu(): void
    {
        $stock = User::factory()->warehouseOperator()->create();
        $warehouse = Warehouse::factory()->create();
        $cell = WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'A-01-03', 'note' => 'Top shelf']);

        $this->actingAs($stock)->get(route('cells.index'))->assertOk()->assertSee('A-01-03')->assertSee('Top shelf')
            ->assertSee(route('cells.show', $cell), false)
            ->assertSee(__('nav.cells'))->assertSee(__('nav.cell_moves'));
        $this->actingAs($stock)->get(route('cells.move'))->assertOk()->assertSee(__('cells.move.scan_label'));
        $this->actingAs($stock)->get(route('cells.show', $cell))->assertOk()->assertSee('A-01-03')->assertSee($warehouse->name)->assertSee('Top shelf');
    }

    public function test_sales_cannot_open_the_cell_screens(): void
    {
        $rep = User::factory()->operator()->create();
        $cell = WarehouseCell::factory()->create();

        $this->actingAs($rep)->get(route('cells.index'))->assertForbidden();
        $this->actingAs($rep)->get(route('cells.move'))->assertForbidden();
        $this->actingAs($rep)->get(route('cells.show', $cell))->assertForbidden();
        $this->actingAs($rep)->get(route('cells.labels', ['warehouse' => $cell->warehouse_id]))->assertForbidden();
        $this->actingAs($rep)->get(route('dashboard'))->assertDontSee(__('nav.cell_moves'));

        Livewire::actingAs($rep)->test(Cells::class)->assertForbidden();
        Livewire::actingAs($rep)->test(CellMove::class)->assertForbidden();
    }

    public function test_a_reader_of_the_stock_sees_cells_but_cannot_change_or_move(): void
    {
        $manager = User::factory()->manager()->create();
        $cell = WarehouseCell::factory()->create(['code' => 'R-01']);

        $this->actingAs($manager)->get(route('cells.index'))->assertOk()->assertSee('R-01')->assertDontSee('data-add-cells', false);
        $this->actingAs($manager)->get(route('cells.move'))->assertForbidden();

        Livewire::actingAs($manager)->test(Cells::class)
            ->set('codes', 'R-02')->call('addCells')->assertForbidden();
        Livewire::actingAs($manager)->test(Cells::class)->call('toggle', $cell->id)->assertForbidden();
        Livewire::actingAs($manager)->test(Cells::class)->call('editNote', $cell->id)->assertForbidden();

        $this->assertSame(1, WarehouseCell::query()->count());
        $this->assertTrue($cell->fresh()->is_active);
    }

    public function test_adding_cells_reports_created_existing_and_invalid_codes(): void
    {
        $stock = User::factory()->warehouseOperator()->create();
        $warehouse = Warehouse::factory()->create();
        WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'A-01']);

        Livewire::actingAs($stock)->test(Cells::class)
            ->assertSet('warehouse', (string) $warehouse->id)
            ->set('adding', true)
            ->set('codes', "a-02\nB 01; a-01, bad code!")
            ->call('addCells')
            ->assertHasNoErrors()
            ->assertSet('added.created', ['A-02', 'B01'])
            ->assertSet('added.existing', ['A-01'])
            ->assertSet('added.invalid', ['bad code!'])
            ->assertSee(__('cells.add.created', ['count' => 2]))
            ->assertSee('bad code!');

        $this->assertSame(['A-01', 'A-02', 'B01'], WarehouseCell::query()->where('warehouse_id', $warehouse->id)->orderBy('code')->pluck('code')->all());
        $this->assertSame($stock->id, WarehouseCell::query()->where('code', 'A-02')->value('created_by'));
    }

    public function test_note_is_edited_and_an_empty_cell_is_switched_off_and_on(): void
    {
        $stock = User::factory()->warehouseOperator()->create();
        $cell = WarehouseCell::factory()->create(['code' => 'N-01']);

        Livewire::actingAs($stock)->test(Cells::class)
            ->call('editNote', $cell->id)
            ->set('note', 'Fragile goods')
            ->call('saveNote')
            ->assertHasNoErrors()
            ->assertSee('Fragile goods')
            ->call('toggle', $cell->id)
            ->assertSee(__('cells.status.off'));

        $this->assertSame('Fragile goods', $cell->fresh()->note);
        $this->assertFalse($cell->fresh()->is_active);

        Livewire::actingAs($stock)->test(Cells::class)->call('toggle', $cell->id);
        $this->assertTrue($cell->fresh()->is_active);
    }

    public function test_a_cell_that_holds_goods_cannot_be_switched_off(): void
    {
        $stock = User::factory()->warehouseOperator()->create();
        $warehouse = Warehouse::factory()->create();
        $withSerial = WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'S-01']);
        $withQuantity = WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'Q-01']);
        $serialized = $this->serializedItem($warehouse);
        $this->receiveSerials($stock, $warehouse, $serialized, ['CELL0001']);
        app(CellStorage::class)->placeSerial(ItemSerial::query()->sole(), $withSerial, $stock);
        app(CellStorage::class)->addQuantity($withQuantity, Item::factory()->create(['is_serialized' => false]), '3', $stock);

        foreach ([$withSerial, $withQuantity] as $cell) {
            Livewire::actingAs($stock)->test(Cells::class)
                ->call('toggle', $cell->id)
                ->assertSee(__('cells.errors.not_empty', ['cell' => $cell->code]));

            $this->assertTrue($cell->fresh()->is_active);
        }
    }

    public function test_the_list_counts_the_contents_and_shows_goods_without_a_cell(): void
    {
        $stock = User::factory()->warehouseOperator()->create();
        $warehouse = Warehouse::factory()->create();
        $cell = WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'C-01']);
        $cable = Item::factory()->create(['is_serialized' => false, 'name' => 'Patch cable']);
        ItemStock::factory()->create(['item_id' => $cable->id, 'warehouse_id' => $warehouse->id, 'quantity' => '10', 'reserved' => '0']);
        app(CellStorage::class)->addQuantity($cell, $cable, '4', $stock);

        Livewire::actingAs($stock)->test(Cells::class)
            ->assertSee(__('cells.unplaced.hint'))
            ->assertSeeInOrder(['data-unplaced', 'Patch cable', '10', '4', '6'], false)
            ->set('search', 'zz')
            ->assertDontSee(route('cells.show', $cell), false)
            ->set('search', 'c-0')
            ->assertSee(route('cells.show', $cell), false)
            ->assertSee(route('cells.labels', ['warehouse' => $warehouse->id, 'search' => 'c-0']));
    }

    public function test_scanning_a_cell_and_a_serial_puts_the_unit_into_the_cell(): void
    {
        $stock = User::factory()->warehouseOperator()->create();
        $warehouse = Warehouse::factory()->create();
        $first = WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'A-01']);
        $second = WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'A-02']);
        WarehouseCell::factory()->inactive()->create(['warehouse_id' => $warehouse->id, 'code' => 'OFF-1']);
        $item = $this->serializedItem($warehouse);
        $this->receiveSerials($stock, $warehouse, $item, ['MOVE0001']);
        $serial = ItemSerial::query()->sole();

        $screen = Livewire::actingAs($stock)->test(CellMove::class)
            ->set('scanInput', 'move0001')->call('scan')
            ->assertHasErrors('scanInput')
            ->assertSee(__('cells.move.cell_unknown', ['code' => 'move0001']))
            ->set('scanInput', 'off-1')->call('scan')
            ->assertSee(__('cells.move.cell_off', ['cell' => 'OFF-1']))
            ->assertSet('cellId', null)
            ->set('scanInput', 'a-01')->call('scan')
            ->assertHasNoErrors()
            ->assertSet('cellId', $first->id)
            ->assertSet('scanInput', '')
            ->set('scanInput', 'move0001')->call('scan')
            ->assertHasNoErrors()
            ->assertSee(__('cells.move.placed', ['cell' => 'A-01']));

        $this->assertSame($first->id, $serial->fresh()->cell_id);
        $movement = CellMovement::query()->sole();
        $this->assertSame([$serial->id, null, $first->id, CellMovement::PLACED, $stock->id], [$movement->item_serial_id, $movement->from_cell_id, $movement->to_cell_id, $movement->reason, $movement->causer_id]);

        $screen->set('scanInput', 'MOVE0001')->call('scan')
            ->assertSee(__('cells.move.already', ['cell' => 'A-01']))
            ->set('scanInput', 'A-02')->call('scan')
            ->set('scanInput', 'MOVE0001')->call('scan')
            ->assertSee(__('cells.move.moved', ['from' => 'A-01', 'cell' => 'A-02']))
            ->set('scanInput', 'NOPE9999')->call('scan')
            ->assertHasErrors('scanInput')
            ->assertSee(__('cells.move.not_found'));

        $this->assertSame($second->id, $serial->fresh()->cell_id);
        $this->assertSame(2, CellMovement::query()->count());
        $this->assertSame(CellMovement::MOVED, CellMovement::query()->latest('id')->value('reason'));
    }

    public function test_a_serial_shared_by_two_items_asks_which_item(): void
    {
        $stock = User::factory()->warehouseOperator()->create();
        $warehouse = Warehouse::factory()->create();
        $cell = WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'D-01']);
        $router = $this->serializedItem($warehouse, '10', ['name' => 'Router X']);
        $switch = $this->serializedItem($warehouse, '10', ['name' => 'Switch Y']);
        $this->receiveSerials($stock, $warehouse, $router, ['SAME0001']);
        $this->receiveSerials($stock, $warehouse, $switch, ['SAME0001']);
        $chosen = ItemSerial::query()->where('item_id', $switch->id)->sole();

        Livewire::actingAs($stock)->test(CellMove::class)
            ->set('scanInput', 'D-01')->call('scan')
            ->set('scanInput', 'SAME0001')->call('scan')
            ->assertSee(__('cells.move.choose', ['serial' => 'SAME0001']))
            ->assertSee('Router X')->assertSee('Switch Y')
            ->call('placeChosen', $chosen->id)
            ->assertSee(__('cells.move.placed', ['cell' => 'D-01']));

        $this->assertSame($cell->id, $chosen->fresh()->cell_id);
        $this->assertNull(ItemSerial::query()->where('item_id', $router->id)->sole()->cell_id);
    }

    public function test_a_quantity_is_put_away_moved_and_taken_out(): void
    {
        $stock = User::factory()->warehouseOperator()->create();
        $warehouse = Warehouse::factory()->create();
        $first = WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'B-01']);
        $second = WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'B-02']);
        $cable = Item::factory()->create(['is_serialized' => false, 'name' => 'Patch cable', 'sku' => 'CBL-1']);
        $this->serializedItem($warehouse, '10', ['name' => 'Patch router']);
        $storage = app(CellStorage::class);

        $screen = Livewire::actingAs($stock)->test(CellMove::class)
            ->set('quantity', '5')->call('putQuantity')
            ->assertHasErrors('quantity')
            ->set('scanInput', 'B-01')->call('scan')
            ->set('itemSearch', 'Patch')
            ->assertSee('Patch cable')->assertDontSee('Patch router')
            ->set('itemSearch', 'CBL-1')->call('findItem')
            ->assertSet('itemId', $cable->id)
            ->set('quantity', '5')->call('putQuantity')
            ->assertHasNoErrors()
            ->assertSet('itemId', null);

        $this->assertSame('5.000', $storage->quantityIn($first, $cable->id));
        $this->assertSame(CellMovement::PLACED, CellMovement::query()->sole()->reason);

        $screen->set('scanInput', 'B-02')->call('scan')
            ->call('chooseItem', $cable->id)
            ->assertSeeInOrder([__('cells.move.lies_in'), 'B-01', '(5)'])
            ->set('quantity', '2')->set('sourceCode', 'zz-99')->call('putQuantity')
            ->assertHasErrors('sourceCode')
            ->set('sourceCode', 'b-01')->set('quantity', '9')->call('putQuantity')
            ->assertHasErrors('quantity')
            ->set('quantity', '2')->call('putQuantity')
            ->assertHasNoErrors();

        $this->assertSame('3.000', $storage->quantityIn($first, $cable->id));
        $this->assertSame('2.000', $storage->quantityIn($second, $cable->id));

        $screen->call('chooseItem', $cable->id)
            ->set('quantity', '1.5')->call('takeQuantity')
            ->assertHasNoErrors();

        $this->assertSame('0.500', $storage->quantityIn($second, $cable->id));
        $this->assertSame([CellMovement::PLACED, CellMovement::MOVED, CellMovement::REMOVED], CellMovement::query()->orderBy('id')->pluck('reason')->all());
        $this->assertSame(2, CellStock::query()->where('quantity', '>', 0)->count());
    }

    public function test_the_cell_page_shows_its_contents_and_changes(): void
    {
        $stock = User::factory()->warehouseOperator()->create();
        $warehouse = Warehouse::factory()->create();
        $cell = WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'E-01']);
        $item = $this->serializedItem($warehouse);
        $this->receiveSerials($stock, $warehouse, $item, ['SHOW0001']);
        $serial = ItemSerial::query()->sole();
        $storage = app(CellStorage::class);
        $storage->placeSerial($serial, $cell, $stock, CellMovement::PLACED);
        $storage->addQuantity($cell, Item::factory()->create(['is_serialized' => false, 'name' => 'Patch cable']), '7', $stock);

        $this->actingAs($stock)->get(route('cells.show', $cell))->assertOk()
            ->assertSee('SHOW0001')->assertSee(route('serials.show', $serial), false)
            ->assertSee('Patch cable')
            ->assertSeeInOrder(['data-cell-movements', $stock->name, __('cells.reasons.placed')], false);
    }

    public function test_the_label_sheet_prints_one_label_per_cell_with_a_barcode(): void
    {
        $stock = User::factory()->warehouseOperator()->create();
        $warehouse = Warehouse::factory()->create();
        $first = WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'L-01-01']);
        WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'L-01-02']);
        WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'M-05']);
        WarehouseCell::factory()->create(['code' => 'OTHER-1']);

        $this->actingAs($stock)->get(route('cells.labels', ['warehouse' => $warehouse->id]))->assertOk()
            ->assertSee('size: 58mm 40mm', false)
            ->assertSee('data-cell-label="L-01-01"', false)->assertSee('data-cell-label="L-01-02"', false)->assertSee('data-cell-label="M-05"', false)
            ->assertSee('<svg', false)
            ->assertSee($warehouse->name)
            ->assertDontSee('OTHER-1');

        $this->actingAs($stock)->get(route('cells.labels', ['warehouse' => $warehouse->id, 'search' => 'l-01', 'width' => 100, 'height' => 5000]))->assertOk()
            ->assertSee('size: 100mm 150mm', false)
            ->assertSee('data-cell-label="L-01-02"', false)
            ->assertDontSee('data-cell-label="M-05"', false);

        $this->actingAs($stock)->get(route('cells.labels', ['warehouse' => $warehouse->id, 'cells' => [$first->id]]))->assertOk()
            ->assertSee('data-cell-label="L-01-01"', false)
            ->assertDontSee('data-cell-label="L-01-02"', false);

        $this->actingAs($stock)->get(route('cells.labels'))->assertSessionHasErrors('warehouse');
    }

    public function test_the_serial_screens_show_the_cell(): void
    {
        $stock = User::factory()->warehouseOperator()->create();
        $warehouse = Warehouse::factory()->create();
        $cell = WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'F-07']);
        $item = $this->serializedItem($warehouse);
        $this->receiveSerials($stock, $warehouse, $item, ['SEEN0001']);
        $serial = ItemSerial::query()->sole();
        app(CellStorage::class)->placeSerial($serial, $cell, $stock);

        $this->actingAs($stock)->get(route('serials.show', $serial))->assertOk()
            ->assertSeeInOrder([__('cells.cell'), 'F-07'])
            ->assertSee(route('cells.show', $cell), false);
        $this->actingAs($stock)->get(route('serials.index'))->assertOk()
            ->assertSeeInOrder(['SEEN0001', 'data-serial-cell', 'F-07'], false);
    }
}
