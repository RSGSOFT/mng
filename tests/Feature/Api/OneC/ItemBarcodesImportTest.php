<?php

namespace Tests\Feature\Api\OneC;

use App\Enums\InboundBatchStatus;
use App\Models\InboundBatch;
use App\Models\Item;
use App\Models\ItemBarcode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithOneCApi;
use Tests\TestCase;

/**
 * Spec 02 rev. 6: the optional `barcodes` list of an item record replaces the item's 1C barcode
 * list; an absent key keeps it; bad values fail the record; shared barcodes are saved with a warning.
 */
class ItemBarcodesImportTest extends TestCase
{
    use InteractsWithOneCApi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableInbound();
        $this->issueToken();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function sendItem(string $code, array $overrides, string $updatedAt = '2026-10-16T09:12:44+05:00'): void
    {
        $this->onec('POST', '/items', $this->envelope([
            'units' => [$this->unitRecord()],
            'items' => [$this->itemRecord($code, ['updated_at' => $updatedAt, ...$overrides])],
        ]))->assertStatus(202);
    }

    /**
     * @return list<string>
     */
    private function barcodesOf(string $code): array
    {
        return Item::query()->where('sku', $code)->sole()->barcodes()->pluck('barcode')->all();
    }

    public function test_an_array_replaces_the_list_and_an_absent_key_keeps_it(): void
    {
        $this->sendItem('00-1', ['barcodes' => ['4780012345677', ' 4780012345684 ', '4780012345677']]);
        $this->assertSame(['4780012345677', '4780012345684'], $this->barcodesOf('00-1'), 'trimmed and de-duplicated');

        $this->sendItem('00-1', ['name' => 'Renamed'], '2026-10-16T10:00:00+05:00');
        $this->assertSame('Renamed', Item::query()->sole()->name);
        $this->assertSame(['4780012345677', '4780012345684'], $this->barcodesOf('00-1'), 'absent key keeps the list');

        $this->sendItem('00-1', ['barcodes' => ['4780012345684', 'ABC-1']], '2026-10-16T11:00:00+05:00');
        $this->assertSame(['4780012345684', 'ABC-1'], $this->barcodesOf('00-1'));
        $this->assertSame(1, InboundBatch::query()->latest('id')->first()->counts['updated'], 'a new list counts as a change');

        $this->sendItem('00-1', ['barcodes' => ['4780012345684', 'ABC-1']], '2026-10-16T12:00:00+05:00');
        $this->assertSame(0, InboundBatch::query()->latest('id')->first()->counts['updated'], 'the same list is no change');
    }

    public function test_an_empty_array_or_null_clears_the_list(): void
    {
        $this->sendItem('00-1', ['barcodes' => ['111', '222']]);
        $this->sendItem('00-1', ['barcodes' => []], '2026-10-16T10:00:00+05:00');
        $this->assertSame([], $this->barcodesOf('00-1'));

        $this->sendItem('00-1', ['barcodes' => ['333']], '2026-10-16T11:00:00+05:00');
        $this->sendItem('00-1', ['barcodes' => null], '2026-10-16T12:00:00+05:00');
        $this->assertSame([], $this->barcodesOf('00-1'));
    }

    public function test_up_to_fifty_barcodes_are_accepted_and_more_fail_the_record(): void
    {
        $fifty = array_map(fn (int $n): string => 'BC'.$n, range(1, 50));
        $this->sendItem('00-1', ['barcodes' => [...$fifty, 'BC1']]);
        $this->assertCount(50, $this->barcodesOf('00-1'));

        $this->onec('POST', '/items', $this->envelope([
            'units' => [$this->unitRecord()],
            'items' => [$this->itemRecord('00-2', ['barcodes' => [...$fifty, 'BC51']])],
        ]))->assertStatus(207)
            ->assertJsonPath('rejected.0.errors.0.field', 'barcodes')
            ->assertJsonPath('rejected.0.errors.0.code', 'too_many');
    }

    public function test_invalid_barcodes_fail_the_record_with_the_usual_codes(): void
    {
        $response = $this->onec('POST', '/items', $this->envelope([
            'units' => [$this->unitRecord()],
            'items' => [
                $this->itemRecord('00-1', ['barcodes' => ['ok-1', 'has space']]),
                $this->itemRecord('00-2', ['barcodes' => [str_repeat('9', 65)]]),
                $this->itemRecord('00-3', ['barcodes' => ['   ', 123]]),
                $this->itemRecord('00-4', ['barcodes' => '4780012345677']),
                $this->itemRecord('00-5', ['barcodes' => ["caf\u{00e9}"]]),
                $this->itemRecord('00-6', ['barcodes' => ['4780012345677']]),
            ],
        ]))->assertStatus(207);

        $response->assertJsonCount(5, 'rejected')
            ->assertJsonPath('rejected.0.errors', [['field' => 'barcodes.1', 'code' => 'invalid_characters', 'message' => 'barcodes.1 must contain printable ASCII characters only']])
            ->assertJsonPath('rejected.1.errors.0', ['field' => 'barcodes.0', 'code' => 'too_long', 'message' => 'barcodes.0 is too long'])
            ->assertJsonPath('rejected.2.errors.0.code', 'required')
            ->assertJsonPath('rejected.2.errors.1', ['field' => 'barcodes.1', 'code' => 'must_be_string', 'message' => 'barcodes.1 must be a string'])
            ->assertJsonPath('rejected.3.errors.0', ['field' => 'barcodes', 'code' => 'must_be_array', 'message' => 'barcodes must be an array'])
            ->assertJsonPath('rejected.4.errors.0.code', 'invalid_characters');

        $this->assertSame(['00-6'], Item::query()->pluck('sku')->all());
        $this->assertSame(1, ItemBarcode::query()->count());
    }

    public function test_a_barcode_of_another_item_is_saved_with_a_warning(): void
    {
        $this->sendItem('00-1', ['barcodes' => ['4780012345677']]);
        $local = Item::factory()->create(['sku' => 'LOC-1', 'barcode' => '4780000000017']);

        $this->onec('POST', '/items', $this->envelope([
            'units' => [$this->unitRecord()],
            'items' => [
                $this->itemRecord('00-2', ['barcodes' => ['4780012345677', '4780000000017', '4780099999995']]),
                $this->itemRecord('00-3', ['barcodes' => ['4780099999995']]),
            ],
        ]))->assertStatus(202);

        $this->assertSame(['4780012345677', '4780000000017', '4780099999995'], $this->barcodesOf('00-2'));
        $batch = InboundBatch::query()->latest('id')->first();
        $this->assertSame(InboundBatchStatus::Processed, $batch->status);

        $warnings = collect($batch->errors)->where('code', 'barcode_shared')->values();
        $this->assertCount(2, $warnings);
        $this->assertSame('warning', $warnings[0]['level']);
        $this->assertSame(0, $warnings[0]['index']);
        $this->assertSame($this->guid('item-00-2'), $warnings[0]['id']);
        $this->assertStringContainsString('4780012345677 (item 00-1)', $warnings[0]['message']);
        $this->assertStringContainsString('4780000000017 (item '.$local->sku.')', $warnings[0]['message']);
        $this->assertStringContainsString('4780099999995 (item 00-3)', $warnings[0]['message']);
        $this->assertSame(1, $warnings[1]['index']);
    }

    public function test_a_full_batch_writes_barcodes_with_a_constant_number_of_queries(): void
    {
        $this->seedItemsThroughApi([]);
        $items = array_map(fn (int $n): array => $this->itemRecord('00-'.$n, ['barcodes' => ['478'.str_pad((string) $n, 10, '0', STR_PAD_LEFT), 'X-'.$n]]), range(1, 1000));

        DB::enableQueryLog();
        $this->onec('POST', '/items', $this->envelope(['items' => $items]))->assertStatus(202);
        $barcodeQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'item_barcodes'))->count();
        DB::disableQueryLog();

        $this->assertSame(2000, ItemBarcode::query()->count());
        $this->assertLessThanOrEqual(12, $barcodeQueries, 'barcodes are read, written and checked in bulk, not per item');
    }
}
