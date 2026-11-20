<?php

namespace Tests\Unit\Agreements;

use App\Services\Agreements\Exceptions\AgreementActionException;
use App\Services\Agreements\GoodsTableReader;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsAgreementBlocks;
use Tests\TestCase;

/**
 * Agreement constructor: reading the goods table from the accounting software's Excel export.
 */
class GoodsTableReaderTest extends TestCase
{
    use BuildsAgreementBlocks;

    /**
     * @param  list<list<string|int|float|null>>  $rows
     * @return array{headers: list<string>, rows: list<array{row_no: int, cells: list<string>}>, guesses: array<string, int|null>}
     */
    private function sheet(array $rows): array
    {
        $file = $this->goodsFile($rows);

        return app(GoodsTableReader::class)->sheet($file->getRealPath(), $file->getClientOriginalName());
    }

    /**
     * @param  list<list<string|int|float|null>>  $rows
     * @param  array<string, int|string|null>|null  $mapping
     * @return array{table: array<string, mixed>, warnings: list<array<string, mixed>>, skipped: int}
     */
    private function parse(array $rows, ?array $mapping = null): array
    {
        $sheet = $this->sheet($rows);

        return app(GoodsTableReader::class)->parse($sheet, $mapping ?? $sheet['guesses'], 'UZS');
    }

    #[DataProvider('numbers')]
    public function test_numbers_accept_spaces_and_comma_or_dot(string $raw, ?string $expected): void
    {
        $this->assertSame($expected, GoodsTableReader::decimal($raw));
    }

    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function numbers(): array
    {
        return [
            'no-break spaces and comma' => ["3\u{00A0}437\u{00A0}500,00", '3437500.00'],
            'spaces and comma' => ['3 437 500,5', '3437500.5'],
            'english thousands' => ['3,437,500.00', '3437500.00'],
            'german thousands' => ['3.437.500,25', '3437500.25'],
            'plain dot' => ['12.5', '12.5'],
            'integer' => ['2', '2'],
            'text' => ['two', null],
            'negative' => ['-5', null],
            'empty' => ['', null],
        ];
    }

    public function test_the_sample_header_is_recognised_and_file_sums_are_used(): void
    {
        $sheet = $this->sheet([['Счёт на оплату № 15'], [], ...$this->sampleGoodsRows()]);

        $this->assertSame(['name' => 1, 'unit' => 2, 'quantity' => 3, 'price' => 4, 'vat_rate' => 6, 'net' => 5, 'vat' => 7, 'gross' => 8], $sheet['guesses']);

        $result = app(GoodsTableReader::class)->parse($sheet, $sheet['guesses'], 'UZS');

        $this->assertSame([[
            'name' => 'Кассовый прилавок МИНИ 1500', 'unit' => 'шт', 'quantity' => '2.000', 'price' => 343_750_000, 'net' => 687_500_000,
            'vat_bp' => 1200, 'vat_exempt' => false, 'vat' => 82_500_000, 'gross' => 770_000_000, 'option' => null,
        ]], $result['table']['rows']);
        $this->assertSame([687_500_000, 82_500_000, 770_000_000], [$result['table']['net'], $result['table']['vat'], $result['table']['gross']]);
        $this->assertSame([], $result['warnings']);
    }

    public function test_missing_sums_are_calculated_with_the_default_vat_rate(): void
    {
        $result = $this->parse([
            ['Tovar nomi', 'O‘lchov birligi', 'Miqdori', 'Narxi'],
            ['Stol', 'dona', 3, 1000.55],
            ['Stul', 'dona', '1,5', '200'],
            ['Jami', '', '', ''],
        ]);

        $this->assertSame((int) config('crm.default_tax_rate_bp'), $result['table']['rows'][0]['vat_bp']);
        $this->assertSame([300_165, 36_020, 336_185], [$result['table']['rows'][0]['net'], $result['table']['rows'][0]['vat'], $result['table']['rows'][0]['gross']]);
        $this->assertSame(['1.500', 30_000, 3_600, 33_600], [$result['table']['rows'][1]['quantity'], $result['table']['rows'][1]['net'], $result['table']['rows'][1]['vat'], $result['table']['rows'][1]['gross']]);
        $this->assertSame(369_785, $result['table']['gross']);
        $this->assertCount(2, $result['table']['rows'], 'The total row is not a goods row.');
    }

    public function test_file_sums_that_differ_from_the_calculation_are_kept_and_reported_per_row(): void
    {
        $result = $this->parse([
            ['Name', 'Qty', 'Price', 'Amount', 'VAT rate', 'VAT', 'Total'],
            ['Desk', 2, 100, 200, 0.12, 24, 224],
            ['Chair', 1, 50, 50, '12%', 7, 57],
            ['Lamp', 1, 10, '', 'Без НДС', '', ''],
        ]);

        $this->assertSame([['row' => 3, 'field' => 'vat', 'file' => 700, 'calculated' => 600], ['row' => 3, 'field' => 'gross', 'file' => 5_700, 'calculated' => 5_600]], $result['warnings']);
        $this->assertSame([700, 5_700], [$result['table']['rows'][1]['vat'], $result['table']['rows'][1]['gross']]);
        $this->assertSame([true, 0, 1_000], [$result['table']['rows'][2]['vat_exempt'], $result['table']['rows'][2]['vat'], $result['table']['rows'][2]['gross']]);
        $this->assertSame(1200, $result['table']['rows'][0]['vat_bp'], 'An Excel percent cell arrives as a fraction.');
    }

    public function test_a_two_line_header_is_merged(): void
    {
        $sheet = $this->sheet([
            ['Наименование', 'Кол-во', 'Цена', 'НДС', '', 'Всего'],
            ['', '', '', 'Ставка', 'Сумма', ''],
            ['1', '2', '3', '4', '5', '6'],
            ['Стол', 1, 100, '12%', 12, 112],
        ]);

        $this->assertSame(['НДС Ставка', 'НДС Сумма'], [$sheet['headers'][3], $sheet['headers'][4]]);
        $this->assertSame([3, 4, 5], [$sheet['guesses']['vat_rate'], $sheet['guesses']['vat'], $sheet['guesses']['gross']]);
        $this->assertCount(1, app(GoodsTableReader::class)->parse($sheet, $sheet['guesses'], 'UZS')['table']['rows']);
    }

    public function test_a_required_column_must_be_mapped(): void
    {
        $sheet = $this->sheet($this->sampleGoodsRows());

        $this->expectExceptionObject(new AgreementActionException('goods_columns_required', ['columns' => __('agreements.goods.columns.price')]));
        app(GoodsTableReader::class)->parse($sheet, [...$sheet['guesses'], 'price' => ''], 'UZS');
    }

    public function test_a_file_without_a_header_row_is_refused(): void
    {
        $this->expectExceptionObject(new AgreementActionException('goods_header_missing'));
        $this->sheet([['Стол', 2, 100], ['Стул', 1, 50]]);
    }

    public function test_bad_cells_are_reported_with_row_and_column(): void
    {
        try {
            $this->parse([['Наименование', 'Кол-во', 'Цена'], ['Стол', 'два', 100], ['Стул', 1, 50]]);
            $this->fail('A non-numeric quantity must be refused.');
        } catch (AgreementActionException $exception) {
            $this->assertSame('goods_rows_invalid', $exception->key);
            $this->assertStringContainsString('2 ('.__('agreements.goods.columns.quantity').')', $exception->getMessage());
        }
    }

    public function test_too_many_rows_are_refused(): void
    {
        config(['agreements.goods_import.max_rows' => 3]);
        $rows = [['Наименование', 'Кол-во', 'Цена']];

        foreach (range(1, 4) as $number) {
            $rows[] = ['Товар '.$number, 1, 100];
        }

        $this->expectExceptionObject(new AgreementActionException('goods_too_many_rows', ['max' => 3]));
        $this->parse($rows);
    }

    public function test_files_that_are_too_large_or_not_xlsx_are_refused(): void
    {
        $file = $this->goodsFile($this->sampleGoodsRows(), 'goods.csv');

        try {
            app(GoodsTableReader::class)->sheet($file->getRealPath(), $file->getClientOriginalName());
            $this->fail('Only .xlsx is accepted.');
        } catch (AgreementActionException $exception) {
            $this->assertSame('goods_file_format', $exception->key);
        }

        config(['agreements.goods_import.max_kb' => 1]);
        $file = $this->goodsFile($this->sampleGoodsRows());

        $this->expectException(AgreementActionException::class);
        $this->expectExceptionMessage(__('agreements.errors.goods_file_too_large', ['max' => '0']));
        app(GoodsTableReader::class)->sheet($file->getRealPath(), $file->getClientOriginalName());
    }
}
