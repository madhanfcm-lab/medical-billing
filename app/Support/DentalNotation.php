<?php

namespace App\Support;

/**
 * FDI two-digit tooth numbering. Quadrants 1-4 are permanent teeth (positions 1-8), 5-8 are primary teeth (positions 1-5).
 * Pure functions, no database.
 */
final class DentalNotation
{
    private const PERMANENT = [1 => 'central incisor', 2 => 'lateral incisor', 3 => 'canine', 4 => 'first premolar', 5 => 'second premolar', 6 => 'first molar', 7 => 'second molar', 8 => 'third molar (wisdom)'];

    private const PRIMARY = [1 => 'central incisor', 2 => 'lateral incisor', 3 => 'canine', 4 => 'first molar', 5 => 'second molar'];

    private const QUADRANT = [1 => 'Upper right', 2 => 'Upper left', 3 => 'Lower left', 4 => 'Lower right', 5 => 'Upper right', 6 => 'Upper left', 7 => 'Lower left', 8 => 'Lower right'];

    public const SURFACES = ['M' => 'Mesial', 'D' => 'Distal', 'O' => 'Occlusal / incisal', 'B' => 'Buccal / labial', 'L' => 'Lingual / palatal'];

    /** Rows of the chart, each from the patient's right to left. @return array{upper: list<int>, lower: list<int>} */
    public static function rows(bool $primary): array
    {
        return $primary
            ? ['upper' => [55, 54, 53, 52, 51, 61, 62, 63, 64, 65], 'lower' => [85, 84, 83, 82, 81, 71, 72, 73, 74, 75]]
            : ['upper' => [18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28], 'lower' => [48, 47, 46, 45, 44, 43, 42, 41, 31, 32, 33, 34, 35, 36, 37, 38]];
    }

    /** @return list<string> all 52 valid tooth numbers */
    public static function all(): array
    {
        $out = [];
        foreach ([false, true] as $primary) {
            foreach (self::rows($primary) as $row) {
                foreach ($row as $t) {
                    $out[] = (string) $t;
                }
            }
        }

        return $out;
    }

    public static function isValid(mixed $tooth): bool
    {
        return is_string($tooth) && in_array($tooth, self::all(), true);
    }

    public static function isPrimary(string $tooth): bool
    {
        return (int) $tooth[0] >= 5;
    }

    /** Which outline the chart draws: incisor | canine | premolar | molar. */
    public static function shape(string $tooth): string
    {
        $pos = (int) $tooth[1];

        return match (true) {
            $pos <= 2 => 'incisor',
            $pos === 3 => 'canine',
            self::isPrimary($tooth) => 'molar',
            $pos <= 5 => 'premolar',
            default => 'molar',
        };
    }

    public static function isUpper(string $tooth): bool
    {
        return in_array((int) $tooth[0], [1, 2, 5, 6], true);
    }

    /** "Upper right first molar (16)" */
    public static function name(string $tooth): string
    {
        if (! self::isValid($tooth)) {
            return $tooth;
        }
        $q = (int) $tooth[0];
        $pos = (int) $tooth[1];
        $kind = $q >= 5 ? self::PRIMARY[$pos] : self::PERMANENT[$pos];

        return self::QUADRANT[$q].' '.($q >= 5 ? 'primary ' : '').$kind.' ('.$tooth.')';
    }

    /** Validated, de-duplicated, sorted list of tooth numbers from user input. @return list<string> */
    public static function normalize(mixed $teeth): array
    {
        return collect(is_array($teeth) ? $teeth : [])->map(fn ($t) => (string) $t)->filter(fn ($t) => self::isValid($t))->unique()->sort()->values()->all();
    }
}
