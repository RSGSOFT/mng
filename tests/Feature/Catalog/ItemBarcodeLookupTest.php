<?php

namespace Tests\Feature\Catalog;

use App\Livewire\Catalog\Items\Show as ItemShow;
use App\Livewire\Catalog\LabelPrint;
use App\Livewire\PriceChecker\Screen;
use App\Livewire\Stock\CellMove;
use App\Models\Item;
use App\Models\ItemBarcode;
use App\Models\LabelTemplate;
use App\Models\PriceCheckerDevice;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseCell;
use App\Services\Assistant\StaffAssistantTools;
use App\Support\Labels\LabelData;
use App\Support\PriceChecker\KioskDesign;
use App\Support\PriceChecker\KioskItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Spec 02 rev. 6: the 1C barcode list is used wherever a code is scanned or looked up, and as the
 * price-tag barcode when the item has no local print barcode.
 */
class ItemBarcodeLookupTest extends TestCase
{
    use RefreshDatabase;

    private function itemWithBarcodes(array $barcodes, array $attributes = []): Item
    {
        $item = Item::factory()->priced('1000.00')->create($attributes);

        foreach ($barcodes as $barcode) {
            ItemBarcode::factory()->create(['item_id' => $item->id, 'barcode' => $barcode]);
        }

        return $item;
    }

    public function test_price_checker_finds_an_item_by_a_1c_barcode_and_shows_the_scanned_code(): void
    {
        $device = PriceCheckerDevice::factory()->create();
        $item = $this->itemWithBarcodes(['4780012345677', '4780012345684'], ['name' => 'Trade scale 15 kg', 'barcode' => '2000000000015']);
        KioskDesign::save([...KioskDesign::current(), 'show_barcode' => true]);

        Livewire::test(Screen::class, ['token' => $device->token])
            ->set('code', '4780012345684')
            ->call('lookup')
            ->assertSet('state', 'found')
            ->assertSet('itemId', $item->id)
            ->assertSee('Trade scale 15 kg')
            ->assertSee('4780012345684');

        $this->assertSame('4780012345684', KioskItem::card($item, $device->token, '4780012345684')['barcode']);
        $this->assertSame('2000000000015', KioskItem::card($item, $device->token, $item->sku)['barcode'], 'an SKU scan shows the print barcode');
    }

    public function test_a_shared_barcode_prefers_the_sellable_item_then_the_local_barcode_then_the_lowest_id(): void
    {
        $inactive = $this->itemWithBarcodes(['4780012345677'], ['is_active' => false]);
        $sellable = $this->itemWithBarcodes(['4780012345677']);

        $this->assertSame($sellable->id, KioskItem::find('4780012345677')?->id);
        $this->assertSame($sellable->id, Item::query()->whereScanCode('4780012345677')->orderByScanMatch('4780012345677')->first()?->id);
        $this->assertNotSame($inactive->id, $sellable->id);

        $local = Item::factory()->priced('1000.00')->create(['barcode' => '4780012345677']);
        $this->assertSame($local->id, KioskItem::find('4780012345677')?->id, 'the local barcode wins over a 1C barcode');

        $bySku = Item::factory()->priced('1000.00')->create(['sku' => '4780099999995']);
        $byBarcode = $this->itemWithBarcodes(['4780099999995']);
        $this->assertSame($byBarcode->id, KioskItem::find('4780099999995')?->id, 'a barcode match wins over an SKU match');
        $this->assertNotSame($bySku->id, $byBarcode->id);
    }

    public function test_label_print_queues_an_item_by_its_1c_barcode_and_finds_it_in_the_search(): void
    {
        $this->actingAs(User::factory()->manager()->create());
        LabelTemplate::factory()->default()->create();
        $item = $this->itemWithBarcodes(['4006381333931'], ['name' => 'Cordless drill']);
        Item::factory()->create(['name' => 'Other thing']);

        Livewire::test(LabelPrint::class)
            ->set('search', '4006381333931')->assertSee('Cordless drill')->assertDontSee('Other thing')
            ->call('addFirst')
            ->assertSet('queue', [['item_id' => $item->id, 'serial_id' => null, 'copies' => 1]])
            ->assertSet('search', '');
    }

    public function test_cell_move_finds_an_item_by_its_1c_barcode(): void
    {
        $stock = User::factory()->warehouseOperator()->create();
        $warehouse = Warehouse::factory()->create();
        WarehouseCell::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'B-01']);
        $cable = $this->itemWithBarcodes(['4780012345677'], ['is_serialized' => false, 'name' => 'Patch cable']);

        Livewire::actingAs($stock)->test(CellMove::class)
            ->set('scanInput', 'B-01')->call('scan')
            ->set('itemSearch', '4780012345677')
            ->assertSee('Patch cable')
            ->call('findItem')
            ->assertSet('itemId', $cable->id);
    }

    public function test_staff_assistant_item_search_matches_a_1c_barcode(): void
    {
        $this->itemWithBarcodes(['4780012345677'], ['name' => 'Barcode scanner ZX-1']);
        Item::factory()->create(['name' => 'Other thing']);

        $result = app(StaffAssistantTools::class)->run(User::factory()->operator()->create(), StaffAssistantTools::SEARCH_ITEMS, ['query' => '4780012345677']);

        $this->assertSame(1, $result['rows']);
        $this->assertStringContainsString('Barcode scanner ZX-1', $result['content']);
        $this->assertStringContainsString('1C barcodes: 4780012345677', $result['content']);
    }

    public function test_price_tag_prints_the_local_barcode_else_the_first_1c_barcode_else_the_sku(): void
    {
        $item = Item::factory()->create(['sku' => 'SKU-1', 'barcode' => null]);
        $this->assertSame('SKU-1', LabelData::barcodeValue($item));

        ItemBarcode::factory()->create(['item_id' => $item->id, 'barcode' => '4780012345677']);
        ItemBarcode::factory()->create(['item_id' => $item->id, 'barcode' => '4780012345684']);
        $this->assertSame('4780012345677', LabelData::barcodeValue($item->fresh()));
        $this->assertSame('4780012345677', LabelData::forItem($item->fresh())['fields']['barcode']);

        $item->forceFill(['barcode' => 'LOCAL-1'])->save();
        $this->assertSame('LOCAL-1', LabelData::barcodeValue($item->fresh()));
    }

    public function test_item_page_shows_the_1c_barcodes_read_only(): void
    {
        $this->actingAs(User::factory()->manager()->create());
        $item = $this->itemWithBarcodes(['4780012345677', '4780012345684']);

        Livewire::test(ItemShow::class, ['item' => $item])
            ->assertSeeHtml('data-onec-barcodes')
            ->assertSee(__('catalog.items.onec_barcodes'))
            ->assertSee('4780012345677')
            ->assertSee('4780012345684')
            ->assertSee(__('catalog.items.onec_barcodes_hint'));

        Livewire::test(ItemShow::class, ['item' => Item::factory()->create()])
            ->assertSee(__('catalog.items.onec_barcodes_empty'));
    }
}
