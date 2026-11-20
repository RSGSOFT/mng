<?php

namespace Tests\Feature;

use App\Enums\KbArticleStatus;
use App\Models\CellMovement;
use App\Models\CellStock;
use App\Models\CompanyContact;
use App\Models\CompanyLocation;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\KbArticle;
use App\Models\LabelTemplate;
use App\Models\PriceCheckerDevice;
use App\Models\Warehouse;
use App\Models\WarehouseCell;
use Database\Seeders\CatalogDemoSeeder;
use Database\Seeders\ShowroomDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Demo data for cells, price checkers, price tags and the assistant knowledge: the seeder can run
 * again without adding rows, and it keeps the cell storage rules.
 */
class ShowroomDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeding_twice_keeps_the_same_rows(): void
    {
        $this->seed(CatalogDemoSeeder::class);
        $this->seed(ShowroomDemoSeeder::class);

        $first = $this->counts();

        $this->seed(ShowroomDemoSeeder::class);

        $this->assertSame($first, $this->counts());
        $this->assertSame(
            ['cells' => 8, 'cell_stocks' => 4, 'cell_movements' => 4, 'devices' => 2, 'label_templates' => 1, 'articles' => 18, 'locations' => 1, 'contacts' => 2],
            $first,
        );
    }

    public function test_cells_hold_goods_within_the_warehouse_stock(): void
    {
        $this->seed(CatalogDemoSeeder::class);
        $this->seed(ShowroomDemoSeeder::class);
        $this->seed(ShowroomDemoSeeder::class);

        $warehouse = Warehouse::query()->orderBy('id')->firstOrFail();

        $this->assertSame(8, WarehouseCell::query()->where('warehouse_id', $warehouse->id)->count());
        $this->assertFalse(WarehouseCell::query()->where('code', ShowroomDemoSeeder::SWITCHED_OFF_CELL)->firstOrFail()->is_active);
        $this->assertSame(0, CellStock::query()->whereHas('item', fn ($query) => $query->where('is_serialized', true))->count());

        $switch = Item::query()->where('sku', '00-00002001')->firstOrFail();
        $inCells = (float) CellStock::query()->where('item_id', $switch->id)->sum('quantity');

        $this->assertSame(70.0, $inCells);
        $this->assertLessThanOrEqual((float) ItemStock::query()->where('warehouse_id', $warehouse->id)->where('item_id', $switch->id)->value('quantity'), $inCells);
    }

    public function test_price_checkers_templates_and_assistant_knowledge_exist(): void
    {
        $this->seed(ShowroomDemoSeeder::class);

        $statuses = PriceCheckerDevice::query()->get()->map(fn (PriceCheckerDevice $device): string => $device->status())->all();
        $this->assertEqualsCanonicalizing(['online', 'waiting'], $statuses);
        $this->assertSame(2, PriceCheckerDevice::query()->distinct()->count('token_hash'));

        $this->assertTrue(LabelTemplate::defaultTemplate()?->is_default);

        foreach (['uz', 'ru', 'en'] as $locale) {
            $this->assertSame(6, KbArticle::query()->answerable()->where('locale', $locale)->count());
        }

        $this->assertSame(12, KbArticle::query()->whereNotNull('translation_of_id')->count());
        $this->assertSame(0, KbArticle::query()->where('status', '!=', KbArticleStatus::Published)->count());
        $this->assertSame(1, CompanyLocation::query()->answerable()->count());
        $this->assertSame(2, CompanyContact::query()->answerable()->count());
        $this->assertSame(0, WarehouseCell::query()->count(), 'Without a warehouse no cells are made.');
    }

    public function test_existing_template_and_directory_are_not_duplicated(): void
    {
        LabelTemplate::factory()->default()->create();
        $location = CompanyLocation::factory()->create();
        CompanyContact::factory()->create(['company_location_id' => $location->id]);

        $this->seed(ShowroomDemoSeeder::class);

        $this->assertSame(1, LabelTemplate::query()->count());
        $this->assertSame(1, CompanyLocation::query()->count());
        $this->assertSame(1, CompanyContact::query()->count());
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        return [
            'cells' => WarehouseCell::query()->count(),
            'cell_stocks' => CellStock::query()->count(),
            'cell_movements' => CellMovement::query()->count(),
            'devices' => PriceCheckerDevice::query()->count(),
            'label_templates' => LabelTemplate::query()->count(),
            'articles' => KbArticle::query()->count(),
            'locations' => CompanyLocation::query()->count(),
            'contacts' => CompanyContact::query()->count(),
        ];
    }
}
