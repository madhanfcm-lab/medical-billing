<?php

namespace App\Analytics;

/** One headline figure on the dashboard. Money is carried as integer paise and rendered by the view. */
final class AnalyticsCard
{
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly int|string $value,
        public readonly string $type = 'int',      // money (value = paise) | int | text
        public readonly string $tone = 'primary',  // Bootstrap colour: primary success danger warning info secondary
        public readonly string $icon = 'bi-graph-up',
        public readonly ?string $hint = null,
        public readonly ?string $url = null,       // optional drill-down link (a report or list)
    ) {}

    public static function money(string $key, string $label, int $paise, string $tone = 'primary', string $icon = 'bi-currency-rupee', ?string $hint = null, ?string $url = null): self
    {
        return new self($key, $label, $paise, 'money', $tone, $icon, $hint, $url);
    }

    public static function count(string $key, string $label, int $n, string $tone = 'primary', string $icon = 'bi-hash', ?string $hint = null, ?string $url = null): self
    {
        return new self($key, $label, $n, 'int', $tone, $icon, $hint, $url);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key, 'label' => $this->label, 'type' => $this->type, 'tone' => $this->tone, 'icon' => $this->icon,
            'hint' => $this->hint, 'url' => $this->url,
            // the screen gets rupee strings, never paise or floats
            'value' => $this->type === 'money' ? from_paise((int) $this->value) : $this->value,
        ];
    }
}
