<?php

namespace App\Analytics;

/**
 * A chart definition: plain data that the dashboard view feeds to Chart.js.
 * Money datasets are given in integer paise and converted to rupees here (so the screen never sees float paise).
 */
final class AnalyticsChart
{
    /**
     * @param  string  $type  line | bar | doughnut
     * @param  list<string>  $labels
     * @param  list<array{label: string, data: list<int>, color?: string|list<string>}>  $datasets  data in paise when $money, else counts
     */
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly string $type,
        public readonly array $labels,
        public readonly array $datasets,
        public readonly bool $money = true,
        public readonly ?string $note = null,
        public readonly bool $stacked = false,
        public readonly string $width = 'half',   // full | half
    ) {}

    /** True when there is nothing to draw (every value is zero): the view shows an empty state instead of a blank chart. */
    public function isEmpty(): bool
    {
        foreach ($this->datasets as $set) {
            if (array_sum($set['data']) !== 0) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key, 'title' => $this->title, 'type' => $this->type, 'labels' => $this->labels,
            'money' => $this->money, 'note' => $this->note, 'stacked' => $this->stacked, 'width' => $this->width, 'empty' => $this->isEmpty(),
            'datasets' => array_map(fn (array $s) => [
                'label' => $s['label'],
                'color' => $s['color'] ?? null,
                'data' => array_map(fn ($v) => $this->money ? (float) from_paise((int) $v) : (int) $v, $s['data']),
            ], $this->datasets),
        ];
    }
}
