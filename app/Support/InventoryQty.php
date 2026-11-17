<?php

namespace App\Support;

/**
 * Whole-number maths for stock. Quantities are held as integer thousandths ("milli-units", 2.5 = 2500) and money as
 * integer paise, so nothing in the stock ledger is ever a float. Columns are decimal(x,3) and decimal(x,2).
 */
final class InventoryQty
{
    /** Largest quantity accepted in one line (keeps quantity x cost inside a 64-bit integer). */
    public const MAX_LINE = '999999.999';

    /** Largest unit cost accepted. */
    public const MAX_COST = '9999999.99';

    /** "2.5" / 2.5 / "2.500" -> 2500 */
    public static function milli(string|int|float|null $qty): int
    {
        return (int) round(((float) $qty) * 1000);
    }

    /** 2500 -> "2.500" (for a decimal(x,3) column) */
    public static function column(int $milli): string
    {
        $sign = $milli < 0 ? '-' : '';
        $abs = abs($milli);

        return $sign.intdiv($abs, 1000).'.'.str_pad((string) ($abs % 1000), 3, '0', STR_PAD_LEFT);
    }

    /** 2500 -> "2.5", 3000 -> "3" (for people) */
    public static function show(string|int|float|null $qty): string
    {
        $text = self::column(self::milli($qty));

        return rtrim(rtrim($text, '0'), '.');
    }

    /** Value in paise of a quantity at a unit cost: round(milli x paise / 1000), half away from zero. */
    public static function value(int $milli, int $costPaise): int
    {
        $product = abs($milli) * abs($costPaise);
        $rounded = intdiv($product + 500, 1000);

        return ($milli < 0) !== ($costPaise < 0) ? -$rounded : $rounded;
    }

    /** Unit cost in paise implied by a value and quantity (rounded). */
    public static function unitCost(int $valuePaise, int $milli): int
    {
        if ($milli === 0) {
            return 0;
        }

        return (int) round(($valuePaise * 1000) / $milli);
    }

    /** The share of $valuePaise that belongs to $part of $whole (both thousandths), rounded to a paisa. */
    public static function share(int $valuePaise, int $part, int $whole): int
    {
        if ($whole === 0 || $part === 0) {
            return 0;
        }
        if ($part === $whole) {
            return $valuePaise;
        }
        $negative = (int) ($valuePaise < 0) + (int) ($whole < 0) + (int) ($part < 0) === 1 || (int) ($valuePaise < 0) + (int) ($whole < 0) + (int) ($part < 0) === 3;
        [$v, $p, $w] = [abs($valuePaise), abs($part), abs($whole)];

        $whole_ = intdiv($v, $w);
        $rem = $v % $w;
        $tail = $rem > intdiv(PHP_INT_MAX, max($p, 1))
            ? (int) round($rem * $p / $w)                 // astronomically large stock: float is plenty accurate here
            : intdiv($rem * $p * 2 + $w, 2 * $w);          // exact integer rounding
        $share = $whole_ * $p + $tail;

        return $negative ? -$share : $share;
    }
}
