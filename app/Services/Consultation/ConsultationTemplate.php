<?php

namespace App\Services\Consultation;

use App\Enums\Specialty;

/**
 * A consultation template read from a config definition (config/consultation_templates/*.php). It knows its sections and fields, expands
 * paired fields (right/left) into two stored keys, and says how a stored value is shown. It never touches the database.
 *
 * Field keys of a definition: key, type (text|textarea|number|integer|select|date|rows|computed), label, unit, min, max, step, decimals,
 * maxlength, options (value => label), required (enforced when the consultation is finalized), required_with (other field keys, enforced
 * always), lt (another field key this one must be below), pair (['r' => 'Right eye', 'l' => 'Left eye'] stores key_r and key_l),
 * default, placeholder, help, min_date / max_date ('today'), creates_follow_up (the date becomes a follow-up when finalized),
 * rows (sub-fields of a repeating "rows" field) and max_rows, computed ('bmi' from weight_kg and height_cm).
 */
class ConsultationTemplate
{
    /** @var list<array<string, mixed>> sections with expanded fields */
    private array $sections = [];

    /** @var array<string, array<string, mixed>> every storable field by stored key */
    private array $flat = [];

    /** @param  array<string, mixed>  $definition */
    public function __construct(public readonly Specialty $specialty, private readonly array $definition, public readonly bool $isBasic = false)
    {
        foreach ($definition['sections'] as $section) {
            $items = [];
            foreach ($section['fields'] as $field) {
                $field += ['type' => 'text', 'section' => $section['key']];
                if (isset($field['rows'])) {
                    $field['rows'] = array_map(fn (array $sub) => $sub + ['type' => 'text'], $field['rows']);
                }
                if (isset($field['pair'])) {
                    $cells = [];
                    foreach ($field['pair'] as $suffix => $sideLabel) {
                        $cell = array_diff_key($field, ['pair' => 1]);
                        $cell['key'] = $field['key'].'_'.$suffix;
                        $cell['side'] = $sideLabel;
                        $cell['base'] = $field['key'];
                        $cell['suffix'] = $suffix;
                        $cells[] = $cell;
                        $this->flat[$cell['key']] = $cell;
                    }
                    $items[] = ['paired' => true, 'key' => $field['key'], 'label' => $field['label'], 'unit' => $field['unit'] ?? null, 'cells' => $cells];
                } else {
                    $items[] = $field;
                    $this->flat[$field['key']] = $field;
                }
            }
            $this->sections[] = ['key' => $section['key'], 'title' => $section['title'], 'columns' => $section['columns'] ?? 2, 'fields' => $items];
        }
    }

    public function key(): string
    {
        return (string) $this->definition['key'];
    }

    public function version(): int
    {
        return (int) $this->definition['version'];
    }

    public function title(): string
    {
        return (string) $this->definition['title'];
    }

    /** The honest label of how much this specialty implements (from the specialty registry). */
    public function level(): string
    {
        return $this->specialty->level();
    }

    /** Whether this template shows the visit's prescriptions (they live in the Phase 4 records, never duplicated here). */
    public function showsPrescriptions(): bool
    {
        return (bool) ($this->definition['prescriptions'] ?? false);
    }

    /** @return array<string, mixed> template-wide extras (for example the therapy block of the physiotherapy template) */
    public function extra(string $key, mixed $default = null): mixed
    {
        return $this->definition[$key] ?? $default;
    }

    /** @return list<array<string, mixed>> */
    public function sections(): array
    {
        return $this->sections;
    }

    /** @return array<string, array<string, mixed>> every field by its stored key (paired fields appear once per side) */
    public function fields(): array
    {
        return $this->flat;
    }

    /** @return array<string, mixed>|null */
    public function field(string $key): ?array
    {
        return $this->flat[$key] ?? null;
    }

    /** The stored key(s) a definition key (possibly a pair base) stands for. @return list<string> */
    public function storedKeys(string $key): array
    {
        if (isset($this->flat[$key])) {
            return [$key];
        }

        return collect($this->flat)->filter(fn ($f) => ($f['base'] ?? null) === $key)->keys()->all();
    }

    /** Stored keys that this template does not know (a field removed or renamed in a later version). @param  array<string, mixed>  $data  @return list<string> */
    public function unknownKeys(array $data): array
    {
        return array_values(array_filter(array_keys($data), fn ($k) => ! isset($this->flat[$k])));
    }

    /** Body mass index (kg/m2), one decimal; null when weight or height is missing. */
    public static function bmi(mixed $weightKg, mixed $heightCm): ?float
    {
        if (! is_numeric($weightKg) || ! is_numeric($heightCm) || (float) $heightCm <= 0 || (float) $weightKg <= 0) {
            return null;
        }
        $m = (float) $heightCm / 100;

        return round((float) $weightKg / ($m * $m), 1);
    }

    public static function bmiCategory(?float $bmi): ?string
    {
        return match (true) {
            $bmi === null => null,
            $bmi < 18.5 => __('Underweight'),
            $bmi < 25 => __('Normal'),
            $bmi < 30 => __('Overweight'),
            default => __('Obese'),
        };
    }

    private function plain(float $value, int $decimals, bool $integer): string
    {
        $text = number_format($value, $integer ? 0 : $decimals, '.', '');

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    /** A stored value as text for reading and printing; null when there is nothing to show. @param  array<string, mixed>  $field */
    public function display(array $field, mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }
        $unit = isset($field['unit']) ? ' '.$field['unit'] : '';

        return match ($field['type']) {
            'select' => (string) ($field['options'][$value] ?? $value),
            'date' => format_date($value),
            'number', 'integer' => $this->plain((float) $value, (int) ($field['decimals'] ?? 2), $field['type'] === 'integer').$unit,
            'computed' => number_format((float) $value, 1).$unit.(($c = self::bmiCategory((float) $value)) ? ' ('.$c.')' : ''),
            default => is_scalar($value) ? (string) $value : null,
        };
    }
}
