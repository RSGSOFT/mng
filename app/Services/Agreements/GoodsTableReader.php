<?php

namespace App\Services\Agreements;

use App\Documents\DocumentFormatter;
use App\Services\Agreements\Exceptions\AgreementActionException;
use App\Services\Import\Exceptions\ImportException;
use App\Services\Import\TabularFileReader;
use App\Support\Money;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Exception\OpenSpoutException;

/**
 * Reads the goods table of an agreement from the Excel file the accountant exports from the
 * accounting software (agreement constructor). The rows are data of the agreement only: nothing
 * is matched to the catalogue. Built on TabularFileReader (first sheet, zip-bomb guard, formulas
 * never evaluated: a formula cell contributes the value Excel stored for it).
 *
 * `sheet()` finds the header row (the first row with a name-like and a quantity-like header; a
 * second header line under it, as in "НДС | Ставка, Сумма", is merged) and guesses the column of
 * each field. `parse()` turns the data rows into the table TemplateRenderer prints:
 *
 *  - empty rows, a row of column numbers (1, 2, 3…), "Итого / Всего / Jami / Total" rows and text
 *    lines without a quantity and a price are skipped (the last ones are counted in `skipped`);
 *  - numbers may use spaces or no-break spaces for thousands and a comma or dot for decimals;
 *  - the price is WITHOUT VAT: net = quantity × price, VAT = net × rate, gross = net + VAT, rounded
 *    half-up to the minor unit like order lines (OfferCalculator, net basis). A missing rate is
 *    `crm.default_tax_rate_bp`;
 *  - net, VAT and gross given in the file are used as they are; a warning is returned for each
 *    value that differs from the calculated one by more than 1 minor unit.
 *
 * @phpstan-type Sheet array{headers: list<string>, rows: list<array{row_no: int, cells: list<string>}>, guesses: array<string, int|null>}
 * @phpstan-type GoodsTable array{currency: string, rows: list<array{name: string, unit: string, quantity: string, price: int, net: int, vat_bp: int, vat_exempt: bool, vat: int, gross: int, option: null}>, net: int, vat: int, gross: int}
 */
class GoodsTableReader extends TabularFileReader
{
    /** @var list<string> */
    public const FIELDS = ['name', 'unit', 'quantity', 'price', 'vat_rate', 'net', 'vat', 'gross'];

    /** @var list<string> */
    public const REQUIRED = ['name', 'quantity', 'price'];

    protected const HEADER_SEARCH_ROWS = 30;

    protected const TOTAL_ROW = '/^(итого|всего|jami|жами|total)\b/iu';

    protected const VAT_EXEMPT = '/^(без\s*ндс|qqs\s*siz|qqssiz|no\s*vat|vat\s*exempt|exempt|-|—)$/iu';

    /**
     * @return Sheet
     */
    public function sheet(string $path, string $originalName): array
    {
        $maxKb = (int) config('agreements.goods_import.max_kb');

        if ((int) filesize($path) > $maxKb * 1024) {
            throw new AgreementActionException('goods_file_too_large', ['max' => (string) round($maxKb / 1024, 1)]);
        }

        if (strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) !== 'xlsx' || ! str_starts_with((string) file_get_contents($path, false, null, 0, 4), "PK\x03\x04")) {
            throw new AgreementActionException('goods_file_format');
        }

        try {
            $records = $this->xlsx($path);
        } catch (ImportException|OpenSpoutException) {
            throw new AgreementActionException('goods_file_format');
        }

        $records = array_map(fn (array $cells): array => array_values(array_map(fn (array $cell): string => $this->clean($cell[0]), $cells)), $records);
        $headerIndex = null;

        foreach (array_slice($records, 0, self::HEADER_SEARCH_ROWS, true) as $index => $cells) {
            $guesses = $this->guess($cells);

            if ($guesses['name'] !== null && $guesses['quantity'] !== null) {
                $headerIndex = $index;

                break;
            }
        }

        if ($headerIndex === null) {
            throw new AgreementActionException('goods_header_missing');
        }

        $headers = $records[$headerIndex];
        $first = $headerIndex + 1;
        $guesses = $this->guess($headers);

        if ($this->isSubHeader($records[$first] ?? [], $guesses)) {
            $headers = $this->mergeHeaders($headers, $records[$first]);
            $guesses = $this->guess($headers);
            $first++;
        }

        $width = max(array_map(count(...), [$headers, ...array_slice($records, $first)]));
        $headers = array_pad($headers, $width, '');
        $rows = [];

        foreach (array_slice($records, $first, null, true) as $index => $cells) {
            if (array_filter($cells, fn (string $cell): bool => $cell !== '') === []) {
                continue;
            }

            $rows[] = ['row_no' => $index + 1, 'cells' => array_pad($cells, $width, '')];
        }

        return ['headers' => $headers, 'rows' => $rows, 'guesses' => $guesses];
    }

    /**
     * @param  Sheet  $sheet
     * @param  array<string, int|string|null>  $mapping  field => column index (empty = not in the file)
     * @return array{table: GoodsTable, warnings: list<array{row: int, field: string, file: int, calculated: int}>, skipped: int}
     */
    public function parse(array $sheet, array $mapping, string $currency): array
    {
        $columns = [];

        foreach (self::FIELDS as $field) {
            $column = $mapping[$field] ?? null;
            $columns[$field] = $column === null || $column === '' || ! array_key_exists((int) $column, $sheet['headers']) ? null : (int) $column;
        }

        $missing = array_values(array_filter(self::REQUIRED, fn (string $field): bool => $columns[$field] === null));

        if ($missing !== []) {
            throw new AgreementActionException('goods_columns_required', ['columns' => implode(', ', array_map(fn (string $field): string => __('agreements.goods.columns.'.$field), $missing))]);
        }

        $used = array_filter($columns, fn (?int $column): bool => $column !== null);

        if (count($used) !== count(array_unique($used))) {
            throw new AgreementActionException('goods_columns_distinct');
        }

        $maxRows = (int) config('agreements.goods_import.max_rows');
        $defaultRate = (int) config('crm.default_tax_rate_bp');
        $rows = [];
        $warnings = [];
        $invalid = [];
        $skipped = 0;

        foreach ($sheet['rows'] as $record) {
            $cell = fn (string $field): string => $columns[$field] === null ? '' : (string) ($record['cells'][$columns[$field]] ?? '');

            if ($this->isSkippedRow($record['cells'])) {
                continue;
            }

            // Text lines around the table (group titles, "total items…", signatures) carry no numbers.
            if ($cell('quantity') === '' && $cell('price') === '') {
                $skipped += $cell('name') !== '' ? 1 : 0;

                continue;
            }

            if (count($rows) >= $maxRows) {
                throw new AgreementActionException('goods_too_many_rows', ['max' => $maxRows]);
            }

            $quantity = self::decimal($cell('quantity'));
            $quantity = $quantity === null ? null : DocumentFormatter::round($quantity, 3);
            $price = $this->minor($cell('price'), $currency);
            $rate = $this->rate($cell('vat_rate'), $defaultRate);
            $given = ['net' => $this->optionalMinor($cell('net'), $currency), 'vat' => $this->optionalMinor($cell('vat'), $currency), 'gross' => $this->optionalMinor($cell('gross'), $currency)];

            $problems = array_keys(array_filter([
                'name' => $cell('name') === '',
                'quantity' => $quantity === null || bccomp($quantity, '0', 3) <= 0,
                'price' => $price === null,
                'vat_rate' => $rate === null,
                'net' => $given['net'] === false,
                'vat' => $given['vat'] === false,
                'gross' => $given['gross'] === false,
            ]));

            if ($problems !== []) {
                $invalid[] = $record['row_no'].' ('.implode(', ', array_map(fn (string $field): string => __('agreements.goods.columns.'.$field), $problems)).')';

                continue;
            }

            $calculatedNet = Money::of($price, $currency)->multiplyByQty($quantity)->amount;
            $calculated = ['net' => $calculatedNet, 'vat' => $this->vat($calculatedNet, $rate['bp'])];
            $calculated['gross'] = $calculated['net'] + $calculated['vat'];

            $net = $given['net'] ?? $calculated['net'];
            $vat = $given['vat'] ?? ($rate['exempt'] ? 0 : $this->vat($net, $rate['bp']));
            $gross = $given['gross'] ?? $net + $vat;

            foreach (['net', 'vat', 'gross'] as $field) {
                if ($given[$field] !== null && abs($given[$field] - $calculated[$field]) > 1) {
                    $warnings[] = ['row' => $record['row_no'], 'field' => $field, 'file' => $given[$field], 'calculated' => $calculated[$field]];
                }
            }

            $rows[] = [
                'name' => $cell('name'),
                'unit' => $cell('unit'),
                'quantity' => $quantity,
                'price' => $price,
                'net' => $net,
                'vat_bp' => $rate['bp'],
                'vat_exempt' => $rate['exempt'],
                'vat' => $vat,
                'gross' => $gross,
                'option' => null,
            ];
        }

        if ($invalid !== []) {
            throw new AgreementActionException('goods_rows_invalid', ['rows' => implode('; ', array_slice($invalid, 0, 10)).(count($invalid) > 10 ? '…' : '')]);
        }

        if ($rows === []) {
            throw new AgreementActionException('goods_no_rows');
        }

        return [
            'table' => ['currency' => $currency, 'rows' => $rows, 'net' => array_sum(array_column($rows, 'net')), 'vat' => array_sum(array_column($rows, 'vat')), 'gross' => array_sum(array_column($rows, 'gross'))],
            'warnings' => $warnings,
            'skipped' => $skipped,
        ];
    }

    /**
     * A number as typed in Russian, Uzbek or English: "3 437 500,00", "3,437,500.00", "12.5".
     * Returns a plain non-negative decimal string, or null when it is not a number.
     */
    public static function decimal(string $raw): ?string
    {
        $value = (string) preg_replace('/[\s\x{00A0}\x{202F}\x{2009}\'’`]/u', '', $raw);
        $commas = substr_count($value, ',');
        $dots = substr_count($value, '.');

        if ($commas > 0 && $dots > 0) {
            $decimal = strrpos($value, ',') > strrpos($value, '.') ? ',' : '.';
            $value = str_replace($decimal === ',' ? '.' : ',', '', $value);
            $value = str_replace(',', '.', $value);
        } elseif ($commas > 1 || $dots > 1) {
            $value = str_replace([',', '.'], '', $value);
        } else {
            $value = str_replace(',', '.', $value);
        }

        return preg_match('/^\d+(\.\d+)?$/', $value) === 1 ? $value : null;
    }

    /**
     * Column of each field, guessed from the header texts (ru, uz, en); the first match wins.
     *
     * @param  list<string>  $headers
     * @return array<string, int|null>
     */
    public function guess(array $headers): array
    {
        $guesses = array_fill_keys(self::FIELDS, null);

        foreach ($headers as $column => $header) {
            $field = $this->fieldFor($header);

            if ($field !== null && $guesses[$field] === null) {
                $guesses[$field] = $column;
            }
        }

        return $guesses;
    }

    protected function fieldFor(string $header): ?string
    {
        $text = (string) preg_replace('/\s+/u', ' ', mb_strtolower(str_replace(['ё', '‘', '’', '`', 'ʻ'], ['е', "'", "'", "'", "'"], $header)));
        $has = fn (string ...$needles): bool => array_filter($needles, fn (string $needle): bool => str_contains($text, $needle)) !== [];
        $vat = $has('ндс', 'qqs', 'vat');

        return match (true) {
            $text === '' => null,
            $has('с учетом ндс', 'с ндс', 'qqs bilan', 'with vat', 'incl', 'gross') || in_array($text, ['всего', 'итого', 'jami', 'total'], true) => 'gross',
            $vat && $has('ставк', 'stavk', 'rate', '%') => 'vat_rate',
            $vat && ! $has('без', 'siz', 'excl', 'without') => 'vat',
            $has('стоим', 'сумма', 'summa', 'qiymat', 'amount', 'net') => 'net',
            $has('цена', 'narx', 'baho', 'price') => 'price',
            $has('кол', 'miqdor', 'soni', 'qty', 'quantity') => 'quantity',
            $has('ед.', 'един', 'birlik', "o'lchov", 'unit', 'uom') || $text === 'ед' => 'unit',
            $has('наименован', 'товар', 'номенклатур', 'назван', 'nomi', 'nomlanishi', 'mahsulot', 'tovar', 'name', 'description', 'product', 'item') => 'name',
            default => null,
        };
    }

    /**
     * A second header line: nothing under the name and quantity headers, text elsewhere.
     *
     * @param  list<string>  $cells
     * @param  array<string, int|null>  $guesses
     */
    protected function isSubHeader(array $cells, array $guesses): bool
    {
        $texts = array_filter($cells, fn (string $cell): bool => $cell !== '' && self::decimal($cell) === null);

        return $texts !== [] && ($cells[$guesses['name']] ?? '') === '' && ($cells[$guesses['quantity']] ?? '') === '' && ! $this->isSkippedRow($cells);
    }

    /**
     * "НДС | (merged)" over "Ставка | Сумма" becomes "НДС Ставка", "НДС Сумма".
     *
     * @param  list<string>  $headers
     * @param  list<string>  $sub
     * @return list<string>
     */
    protected function mergeHeaders(array $headers, array $sub): array
    {
        $merged = [];
        $parent = '';

        for ($column = 0; $column < max(count($headers), count($sub)); $column++) {
            $own = $headers[$column] ?? '';
            $below = $sub[$column] ?? '';
            $parent = $own !== '' ? $own : ($below !== '' ? $parent : '');
            $merged[] = trim($parent.' '.$below);
        }

        return $merged;
    }

    /**
     * Totals rows and the row of column numbers under the header.
     *
     * @param  list<string>  $cells
     */
    protected function isSkippedRow(array $cells): bool
    {
        $filled = array_values(array_filter($cells, fn (string $cell): bool => $cell !== ''));

        if (array_filter($filled, fn (string $cell): bool => preg_match(self::TOTAL_ROW, $cell) === 1) !== []) {
            return true;
        }

        return count($filled) > 2 && $filled === array_map(strval(...), range(1, count($filled)));
    }

    /**
     * @return array{bp: int, exempt: bool}|null null = not a rate
     */
    protected function rate(string $raw, int $default): ?array
    {
        if ($raw === '') {
            return ['bp' => $default, 'exempt' => false];
        }

        if (preg_match(self::VAT_EXEMPT, $raw) === 1) {
            return ['bp' => 0, 'exempt' => true];
        }

        $percent = self::decimal(str_replace('%', '', $raw));

        if ($percent === null) {
            return null;
        }

        // Excel stores a percent cell as a fraction: 12% arrives as 0.12.
        if (! str_contains($raw, '%') && bccomp($percent, '0', 6) > 0 && bccomp($percent, '1', 6) < 0) {
            $percent = bcmul($percent, '100', 6);
        }

        $bp = (int) DocumentFormatter::round(bcmul($percent, '100', 6), 0);

        return $bp > 10000 ? null : ['bp' => $bp, 'exempt' => false];
    }

    protected function vat(int $net, int $rateBp): int
    {
        return (int) DocumentFormatter::round(bcdiv(bcmul((string) $net, (string) $rateBp, 0), '10000', 6), 0);
    }

    protected function minor(string $raw, string $currency): ?int
    {
        $decimal = self::decimal($raw);

        if ($decimal === null) {
            return null;
        }

        try {
            return Money::fromMajorRoundedHalfUp($decimal, $currency)[0]->amount;
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** Null = empty cell (calculate), false = not a number. */
    protected function optionalMinor(string $raw, string $currency): int|false|null
    {
        if ($raw === '') {
            return null;
        }

        return $this->minor($raw, $currency) ?? false;
    }

    protected function clean(string $text): string
    {
        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    /**
     * A formula cell gives the value Excel calculated and stored; the formula itself is never run.
     *
     * @return array{0: string, 1: bool}
     */
    protected function cell(mixed $cell): array
    {
        if ($cell instanceof Cell\FormulaCell) {
            $computed = $cell->getComputedValue();

            return [is_int($computed) || is_float($computed) || is_string($computed) ? (string) $computed : '', true];
        }

        return parent::cell($cell);
    }
}
