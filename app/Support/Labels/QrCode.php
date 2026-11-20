<?php

namespace App\Support\Labels;

use InvalidArgumentException;

/**
 * QR code (ISO/IEC 18004) for short texts such as links: byte mode, error correction level M,
 * versions 1 to 10 (up to 213 bytes). Rendered as an inline SVG so it prints and scales sharply.
 */
final class QrCode
{
    /** Longest text, in bytes, that fits version 10 at level M. */
    public const MAX_BYTES = 213;

    /**
     * Level M block layout per version: error-correction codewords per block, then pairs of
     * (number of blocks, data codewords per block).
     *
     * @var array<int, array{0: int, 1: list<array{0: int, 1: int}>}>
     */
    private const BLOCKS = [
        1 => [10, [[1, 16]]],
        2 => [16, [[1, 28]]],
        3 => [26, [[1, 44]]],
        4 => [18, [[2, 32]]],
        5 => [24, [[2, 43]]],
        6 => [16, [[4, 27]]],
        7 => [18, [[4, 31]]],
        8 => [22, [[2, 38], [2, 39]]],
        9 => [22, [[3, 36], [2, 37]]],
        10 => [26, [[4, 43], [1, 44]]],
    ];

    /** @var array<int, list<int>> Centres of the alignment patterns per version. */
    private const ALIGNMENT = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34],
        7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
    ];

    /** Quiet zone, in modules, around the symbol. */
    private const QUIET = 4;

    public static function canEncode(string $text): bool
    {
        return $text !== '' && strlen($text) <= self::MAX_BYTES;
    }

    /**
     * Inline SVG of the code (dark modules as one path), or null when the text does not fit.
     */
    public static function svg(string $text): ?string
    {
        if (! self::canEncode($text)) {
            return null;
        }

        $matrix = self::matrix($text);
        $size = count($matrix);
        $path = '';

        foreach ($matrix as $y => $row) {
            $x = 0;

            while ($x < $size) {
                if (! $row[$x]) {
                    $x++;

                    continue;
                }

                $start = $x;

                while ($x < $size && $row[$x]) {
                    $x++;
                }

                $path .= 'M'.($start + self::QUIET).' '.($y + self::QUIET).'h'.($x - $start).'v1h-'.($x - $start).'z';
            }
        }

        $box = $size + 2 * self::QUIET;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$box.' '.$box.'" shape-rendering="crispEdges" role="img">'
            .'<rect width="'.$box.'" height="'.$box.'" fill="#ffffff"/><path fill="#000000" d="'.$path.'"/></svg>';
    }

    /**
     * The symbol as rows of modules (true = dark), without the quiet zone.
     *
     * @return list<list<bool>>
     */
    public static function matrix(string $text): array
    {
        if (! self::canEncode($text)) {
            throw new InvalidArgumentException('The text does not fit a version 10 QR code.');
        }

        $version = self::versionFor(strlen($text));
        $size = 17 + 4 * $version;
        $codewords = self::interleave($version, self::dataCodewords($text, $version));

        [$modules, $reserved] = self::functionPatterns($version, $size);
        $modules = self::placeData($modules, $reserved, $codewords, $size);

        $best = null;
        $bestPenalty = PHP_INT_MAX;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = self::writeFormat(self::applyMask($modules, $reserved, $mask, $size), $mask, $size);
            $penalty = self::penalty($candidate, $size);

            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $best = $candidate;
            }
        }

        return $best;
    }

    private static function versionFor(int $bytes): int
    {
        foreach (self::BLOCKS as $version => [, $groups]) {
            $capacity = array_sum(array_map(fn (array $group): int => $group[0] * $group[1], $groups));
            $header = $version < 10 ? 12 : 20;

            if ($bytes * 8 + $header <= $capacity * 8) {
                return $version;
            }
        }

        throw new InvalidArgumentException('The text does not fit a version 10 QR code.');
    }

    /**
     * Mode indicator, length, the bytes, terminator and padding up to the data capacity.
     *
     * @return list<int>
     */
    private static function dataCodewords(string $text, int $version): array
    {
        $capacity = array_sum(array_map(fn (array $group): int => $group[0] * $group[1], self::BLOCKS[$version][1]));
        $bits = '0100'.str_pad(decbin(strlen($text)), $version < 10 ? 8 : 16, '0', STR_PAD_LEFT);

        foreach (unpack('C*', $text) as $byte) {
            $bits .= str_pad(decbin($byte), 8, '0', STR_PAD_LEFT);
        }

        $bits .= str_repeat('0', min(4, $capacity * 8 - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);

        $codewords = array_map(bindec(...), str_split($bits, 8));

        for ($pad = 0; count($codewords) < $capacity; $pad++) {
            $codewords[] = $pad % 2 === 0 ? 0xEC : 0x11;
        }

        return $codewords;
    }

    /**
     * Split the data into blocks, add Reed-Solomon codewords to each and interleave them.
     *
     * @param  list<int>  $data
     * @return list<int>
     */
    private static function interleave(int $version, array $data): array
    {
        [$ecLength, $groups] = self::BLOCKS[$version];
        $divisor = self::reedSolomonDivisor($ecLength);
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;

        foreach ($groups as [$count, $length]) {
            for ($block = 0; $block < $count; $block++) {
                $chunk = array_slice($data, $offset, $length);
                $offset += $length;
                $dataBlocks[] = $chunk;
                $ecBlocks[] = self::reedSolomonRemainder($chunk, $divisor);
            }
        }

        $result = [];
        $longest = max(array_map(count(...), $dataBlocks));

        for ($index = 0; $index < $longest; $index++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$index])) {
                    $result[] = $block[$index];
                }
            }
        }

        for ($index = 0; $index < $ecLength; $index++) {
            foreach ($ecBlocks as $block) {
                $result[] = $block[$index];
            }
        }

        return $result;
    }

    /**
     * @return list<int>
     */
    private static function reedSolomonDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;

        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::multiply($result[$j], $root);

                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }

            $root = self::multiply($root, 0x02);
        }

        return $result;
    }

    /**
     * @param  list<int>  $data
     * @param  list<int>  $divisor
     * @return list<int>
     */
    private static function reedSolomonRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);

        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;

            foreach ($divisor as $index => $coefficient) {
                $result[$index] ^= self::multiply($coefficient, $factor);
            }
        }

        return $result;
    }

    /** Product of two field elements of GF(2^8) modulo 0x11D. */
    private static function multiply(int $x, int $y): int
    {
        $z = 0;

        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }

    /**
     * Finder, timing and alignment patterns, the dark module and the reserved format/version areas.
     *
     * @return array{0: list<list<bool>>, 1: list<list<bool>>} modules and which of them are fixed
     */
    private static function functionPatterns(int $version, int $size): array
    {
        $modules = array_fill(0, $size, array_fill(0, $size, false));
        $reserved = $modules;
        $set = function (int $x, int $y, bool $dark) use (&$modules, &$reserved, $size): void {
            if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) {
                $modules[$y][$x] = $dark;
                $reserved[$y][$x] = true;
            }
        };

        for ($i = 0; $i < $size; $i++) {
            $set(6, $i, $i % 2 === 0);
            $set($i, 6, $i % 2 === 0);
        }

        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$centerX, $centerY]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $distance = max(abs($dx), abs($dy));
                    $set($centerX + $dx, $centerY + $dy, $distance !== 2 && $distance !== 4);
                }
            }
        }

        $centers = self::ALIGNMENT[$version];
        $last = count($centers) - 1;

        foreach ($centers as $i => $centerY) {
            foreach ($centers as $j => $centerX) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;
                }

                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $set($centerX + $dx, $centerY + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }

        // Format areas (filled per mask later) and the always-dark module.
        for ($i = 0; $i <= 8; $i++) {
            $set(8, $i, false);
            $set($i, 8, false);
        }

        for ($i = 0; $i < 8; $i++) {
            $set($size - 1 - $i, 8, false);
            $set(8, $size - 1 - $i, false);
        }

        $set(6, 8, true);
        $set(8, 6, true);
        $set(8, $size - 8, true);

        if ($version >= 7) {
            $remainder = $version;

            for ($i = 0; $i < 12; $i++) {
                $remainder = ($remainder << 1) ^ (($remainder >> 11) * 0x1F25);
            }

            $bits = ($version << 12) | $remainder;

            for ($i = 0; $i < 18; $i++) {
                $dark = (($bits >> $i) & 1) === 1;
                $a = $size - 11 + $i % 3;
                $b = intdiv($i, 3);
                $set($a, $b, $dark);
                $set($b, $a, $dark);
            }
        }

        return [$modules, $reserved];
    }

    /**
     * Lay the codeword bits in the two-column zigzag from the bottom right corner.
     *
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $reserved
     * @param  list<int>  $codewords
     * @return list<list<bool>>
     */
    private static function placeData(array $modules, array $reserved, array $codewords, int $size): array
    {
        $index = 0;
        $total = count($codewords) * 8;

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }

            for ($vertical = 0; $vertical < $size; $vertical++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $size - 1 - $vertical : $vertical;

                    if (! $reserved[$y][$x] && $index < $total) {
                        $modules[$y][$x] = (($codewords[$index >> 3] >> (7 - ($index & 7))) & 1) === 1;
                        $index++;
                    }
                }
            }
        }

        return $modules;
    }

    /**
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $reserved
     * @return list<list<bool>>
     */
    private static function applyMask(array $modules, array $reserved, int $mask, int $size): array
    {
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($reserved[$y][$x]) {
                    continue;
                }

                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };

                if ($invert) {
                    $modules[$y][$x] = ! $modules[$y][$x];
                }
            }
        }

        return $modules;
    }

    /**
     * Write the two copies of the format information (level M and the mask).
     *
     * @param  list<list<bool>>  $modules
     * @return list<list<bool>>
     */
    private static function writeFormat(array $modules, int $mask, int $size): array
    {
        $data = $mask; // level M is 00 in the two high bits
        $remainder = $data;

        for ($i = 0; $i < 10; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 9) * 0x537);
        }

        $bits = (($data << 10) | $remainder) ^ 0x5412;
        $bit = fn (int $i): bool => (($bits >> $i) & 1) === 1;

        for ($i = 0; $i <= 5; $i++) {
            $modules[$i][8] = $bit($i);
        }

        $modules[7][8] = $bit(6);
        $modules[8][8] = $bit(7);
        $modules[8][7] = $bit(8);

        for ($i = 9; $i < 15; $i++) {
            $modules[8][14 - $i] = $bit($i);
        }

        for ($i = 0; $i < 8; $i++) {
            $modules[8][$size - 1 - $i] = $bit($i);
        }

        for ($i = 8; $i < 15; $i++) {
            $modules[$size - 15 + $i][8] = $bit($i);
        }

        return $modules;
    }

    /**
     * Penalty score of a masked symbol (the four rules of the standard); the lowest wins.
     *
     * @param  list<list<bool>>  $modules
     */
    private static function penalty(array $modules, int $size): int
    {
        $penalty = 0;
        $dark = 0;
        $columns = [];

        for ($y = 0; $y < $size; $y++) {
            $row = '';

            for ($x = 0; $x < $size; $x++) {
                $bit = $modules[$y][$x] ? '1' : '0';
                $row .= $bit;
                $columns[$x] = ($columns[$x] ?? '').$bit;
                $dark += (int) $modules[$y][$x];

                if ($x + 1 < $size && $y + 1 < $size && $modules[$y][$x] === $modules[$y][$x + 1]
                    && $modules[$y][$x] === $modules[$y + 1][$x] && $modules[$y][$x] === $modules[$y + 1][$x + 1]) {
                    $penalty += 3;
                }
            }

            $penalty += self::linePenalty($row);
        }

        foreach ($columns as $column) {
            $penalty += self::linePenalty($column);
        }

        $percent = $dark * 100 / ($size * $size);

        return $penalty + intdiv((int) floor(abs($percent - 50)), 5) * 10;
    }

    /** Runs of five or more equal modules, and finder-like 1:1:3:1:1 patterns, in one row or column. */
    private static function linePenalty(string $line): int
    {
        $penalty = 0;

        preg_match_all('/0{5,}|1{5,}/', $line, $runs);

        foreach ($runs[0] as $run) {
            $penalty += strlen($run) - 2;
        }

        $penalty += 40 * (preg_match_all('/(?=10111010000)/', $line) + preg_match_all('/(?=00001011101)/', $line));

        return $penalty;
    }
}
