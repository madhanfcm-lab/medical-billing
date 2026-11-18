<?php

namespace App\Services\Consultation;

use Illuminate\Validation\Rule;

/**
 * Builds the server-side validation of a consultation from its template definition, and cleans what was submitted. Nothing here is
 * specialty-specific: every rule comes from the field definition (type, range, step, options, required, ...).
 *
 * A draft only checks that what was typed is valid; "required" fields are enforced when the consultation is finalized.
 */
class ConsultationValidator
{
    /**
     * Rules for `data.*` (the request keeps the template's values under the `data` array).
     *
     * @return array<string, list<mixed>>
     */
    public function rules(ConsultationTemplate $template, bool $final): array
    {
        $rules = ['data' => ['nullable', 'array']];
        foreach ($template->fields() as $key => $field) {
            if ($field['type'] === 'computed') {
                continue;   // calculated on the server, never taken from the form
            }
            if ($field['type'] === 'rows') {
                $rules['data.'.$key] = array_merge([$final && ! empty($field['required']) ? 'required' : 'nullable', 'array'], [$final && ! empty($field['required']) ? 'min:1' : 'min:0', 'max:'.($field['max_rows'] ?? 30)]);
                $rules['data.'.$key.'.*'] = ['array'];
                foreach ($field['rows'] as $sub) {
                    $rules['data.'.$key.'.*.'.$sub['key']] = $this->scalarRules($template, $sub, ! empty($sub['required']), $key);
                }

                continue;
            }
            $rules['data.'.$key] = $this->scalarRules($template, $field, $final && ! empty($field['required']));
        }

        return $rules;
    }

    /** @return array<string, string> attribute names for error messages */
    public function attributes(ConsultationTemplate $template): array
    {
        $names = [];
        foreach ($template->fields() as $key => $field) {
            $names['data.'.$key] = isset($field['side']) ? $field['label'].' ('.mb_strtolower($field['side']).')' : $field['label'];
            foreach ($field['rows'] ?? [] as $sub) {
                $names['data.'.$key.'.*.'.$sub['key']] = $field['label'].': '.mb_strtolower($sub['label']);
            }
        }

        return $names;
    }

    /**
     * Before validation: blank text becomes null, computed values are dropped, and repeating rows that are completely blank are removed.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepare(ConsultationTemplate $template, array $data): array
    {
        $out = [];
        foreach ($template->fields() as $key => $field) {
            if (! array_key_exists($key, $data) || $field['type'] === 'computed') {
                continue;
            }
            $value = $data[$key];
            if ($field['type'] === 'rows') {
                $rows = [];
                foreach (is_array($value) ? $value : [] as $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $clean = [];
                    foreach ($field['rows'] as $sub) {
                        $clean[$sub['key']] = $this->blank($row[$sub['key']] ?? null);
                    }
                    if (collect($clean)->contains(fn ($v) => $v !== null)) {
                        $rows[] = $clean;
                    }
                }
                $out[$key] = $rows;

                continue;
            }
            $out[$key] = $this->blank($value);
        }

        return $out;
    }

    /**
     * After validation: numbers become numbers, empty values are dropped and computed fields are calculated (BMI).
     *
     * @param  array<string, mixed>  $data  validated values
     * @return array<string, mixed>
     */
    public function normalize(ConsultationTemplate $template, array $data): array
    {
        $out = [];
        foreach ($template->fields() as $key => $field) {
            $value = $data[$key] ?? null;
            if ($field['type'] === 'rows') {
                $rows = [];
                foreach (is_array($value) ? $value : [] as $row) {
                    $clean = [];
                    foreach ($field['rows'] as $sub) {
                        $v = $this->cast($sub, $row[$sub['key']] ?? null);
                        if ($v !== null) {
                            $clean[$sub['key']] = $v;
                        }
                    }
                    if ($clean !== []) {
                        $rows[] = $clean;
                    }
                }
                if ($rows !== []) {
                    $out[$key] = $rows;
                }

                continue;
            }
            $value = $this->cast($field, $value);
            if ($value !== null) {
                $out[$key] = $value;
            }
        }

        foreach ($template->fields() as $key => $field) {
            if ($field['type'] === 'computed' && ($field['computed'] ?? null) === 'bmi') {
                [$weight, $height] = $field['from'] ?? ['weight_kg', 'height_cm'];
                $bmi = ConsultationTemplate::bmi($out[$weight] ?? null, $out[$height] ?? null);
                if ($bmi !== null) {
                    $out[$key] = $bmi;
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return list<mixed>
     */
    private function scalarRules(ConsultationTemplate $template, array $field, bool $required, ?string $rowsKey = null): array
    {
        $prefix = $rowsKey === null ? 'data.' : 'data.'.$rowsKey.'.*.';
        $rules = [$required ? 'required' : 'nullable'];

        if (! empty($field['required_with'])) {
            $rules[] = 'required_with:'.collect($field['required_with'])->map(fn ($other) => $prefix.$this->sameSide($template, $field, $other))->implode(',');
        }

        switch ($field['type']) {
            case 'text':
                $rules[] = 'string';
                $rules[] = 'max:'.($field['maxlength'] ?? 255);
                break;
            case 'textarea':
                $rules[] = 'string';
                $rules[] = 'max:'.($field['maxlength'] ?? 5000);
                break;
            case 'integer':
                $rules[] = 'integer';
                break;
            case 'number':
                $rules[] = 'numeric';
                $rules[] = 'decimal:0,'.($field['decimals'] ?? 2);
                if (isset($field['step'])) {
                    $rules[] = 'multiple_of:'.$field['step'];
                }
                break;
            case 'select':
                $rules[] = Rule::in(array_map('strval', array_keys($field['options'] ?? [])));
                break;
            case 'date':
                $rules[] = 'date_format:Y-m-d';
                if (($field['min_date'] ?? null) === 'today') {
                    $rules[] = 'after_or_equal:today';
                }
                if (($field['max_date'] ?? null) === 'today') {
                    $rules[] = 'before_or_equal:today';
                }
                break;
        }

        if (in_array($field['type'], ['integer', 'number'], true)) {
            if (isset($field['min'])) {
                $rules[] = 'min:'.$field['min'];
            }
            if (isset($field['max'])) {
                $rules[] = 'max:'.$field['max'];
            }
            if (! empty($field['lt'])) {
                $rules[] = 'lt:'.$prefix.$this->sameSide($template, $field, $field['lt']);
            }
        }

        return $rules;
    }

    /** A reference to another field means the same side (right/left) when that field is paired too. @param  array<string, mixed>  $field */
    private function sameSide(ConsultationTemplate $template, array $field, string $other): string
    {
        if (isset($field['suffix']) && $template->field($other.'_'.$field['suffix']) !== null) {
            return $other.'_'.$field['suffix'];
        }

        return $other;
    }

    /** @param  array<string, mixed>  $field */
    private function cast(array $field, mixed $value): int|float|string|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($field['type']) {
            'integer' => (int) $value,
            'number' => (float) $value + 0,
            default => is_scalar($value) ? trim((string) $value) : null,
        };
    }

    private function blank(mixed $value): mixed
    {
        if (is_string($value)) {
            $value = trim($value);

            return $value === '' ? null : $value;
        }

        return $value;
    }
}
