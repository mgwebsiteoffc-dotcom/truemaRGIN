<?php

namespace App\Support\Competitors;

/**
 * Reads a pack size out of text such as "30 ml", "2 x 100 g" or "Serum 30ml",
 * so prices of different packs can be compared for the same size.
 *
 * Returns [quantity, unit] in ml, g or pc. Returns null when the size is not
 * certain: a missing comparison is better than a wrong one.
 */
class PackSize
{
    private const NUM = '(\d+(?:\.\d+)?)';

    private const UNIT = '(ml|l|ltrs?|lit(?:re|er)s?|kgs?|g|gms?|grams?|pcs?|pieces?|units?)\b';

    public static function parse(?string $text): ?array
    {
        $t = str_replace('×', 'x', mb_strtolower((string) $text));
        $t = preg_replace('/(?<=\d),(?=\d{3}\b)/', '', $t);

        // "2 x 100 ml" and "100 ml x 2"
        if (preg_match('/\b(\d+)\s*x\s*'.self::NUM.'\s*'.self::UNIT.'/', $t, $m)) {
            return self::toBase((int) $m[1] * (float) $m[2], $m[3]);
        }
        if (preg_match('/'.self::NUM.'\s*'.self::UNIT.'\s*x\s*(\d+)\b/', $t, $m)) {
            return self::toBase((float) $m[1] * (int) $m[3], $m[2]);
        }

        // "Pack of 2, 100 ml" does not say whether 100 ml is each or in total.
        if (preg_match('/\b(?:pack|set|combo) of \d+/', $t)) {
            return null;
        }

        preg_match_all('/'.self::NUM.'\s*'.self::UNIT.'/', $t, $found, PREG_SET_ORDER);
        $measures = [];
        $counts = [];
        foreach ($found as $f) {
            $size = self::toBase((float) $f[1], $f[2]);
            if ($size === null) {
                continue;
            }
            if ($size[1] === 'pc') {
                $counts[] = $size;
            } else {
                $measures[] = $size;
            }
        }

        if ($measures) {
            $onePiece = ! array_filter($counts, fn ($c) => $c[0] != 1);

            return $onePiece && count(array_unique($measures, SORT_REGULAR)) === 1 ? $measures[0] : null;
        }

        return count($counts) === 1 ? $counts[0] : null;
    }

    /** "Vitamin C Serum 30ml" becomes "Vitamin C Serum", which finds more rivals. */
    public static function strip(string $name): string
    {
        $words = preg_replace('/\b'.self::NUM.'\s*'.self::UNIT.'/i', ' ', $name);

        return trim(preg_replace('/\s+/', ' ', $words));
    }

    public static function label(?float $qty, ?string $unit): ?string
    {
        return $qty && $unit ? rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.').' '.$unit : null;
    }

    private static function toBase(float $qty, string $unit): ?array
    {
        [$base, $times] = match (true) {
            $unit === 'ml' => ['ml', 1],
            str_starts_with($unit, 'l') => ['ml', 1000],
            str_starts_with($unit, 'kg') => ['g', 1000],
            str_starts_with($unit, 'g') => ['g', 1],
            default => ['pc', 1],
        };

        return $qty > 0 ? [round($qty * $times, 2), $base] : null;
    }
}
