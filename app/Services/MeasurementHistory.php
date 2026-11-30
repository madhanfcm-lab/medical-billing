<?php

namespace App\Services;

use App\Enums\ConsultationStatus;
use App\Models\Patient;
use App\Models\VisitConsultation;
use Illuminate\Support\Collection;

/**
 * A patient's measurements over time (blood pressure, weight, sugar ... and whatever a specialty adds in config/trends.php), read from the values already
 * written in FINAL consultations. Nothing is copied or stored: a corrected consultation corrects its history. No interpretation is made.
 */
class MeasurementHistory
{
    /**
     * @return list<array{key: string, label: string, unit: string, labels: list<string>, points: list<array{date: string, shown: string, values: list<float|null>, note: ?string, visit_id: int}>, latest: ?array<string, mixed>, change: ?array{delta: float, direction: string}}>
     */
    public function for(Patient $patient, int $maxPoints = 40): array
    {
        $consultations = VisitConsultation::query()->where('patient_id', $patient->id)->where('status', ConsultationStatus::Final->value)
            ->with('visit:id,visit_date')->get()
            ->sortBy(fn (VisitConsultation $c) => ($c->visit?->visit_date?->format('Y-m-d') ?? $c->created_at->format('Y-m-d')).'|'.str_pad((string) $c->id, 10, '0', STR_PAD_LEFT))->values();

        $out = [];
        foreach ((array) config('trends.metrics') as $key => $m) {
            $points = $this->points($consultations, $m);
            if ($points->isEmpty()) {
                continue;
            }
            $points = $points->take(-$maxPoints)->values();
            $latest = $points->last();
            $out[] = [
                'key' => $key, 'label' => $m['label'], 'unit' => $m['unit'], 'labels' => $m['labels'], 'points' => $points->all(), 'latest' => $latest,
                'change' => $this->change($points, count($m['keys'])),
            ];
        }

        return $out;
    }

    /** @param  Collection<int, VisitConsultation>  $consultations */
    private function points(Collection $consultations, array $metric): Collection
    {
        return $consultations->map(function (VisitConsultation $c) use ($metric) {
            $data = (array) $c->data;
            $values = array_map(fn (string $k) => isset($data[$k]) && is_numeric($data[$k]) ? (float) $data[$k] : null, $metric['keys']);
            if (collect($values)->every(fn ($v) => $v === null)) {
                return null;
            }
            $date = $c->visit?->visit_date ?? $c->created_at;
            $note = isset($metric['note_key']) && isset($data[$metric['note_key']]) && is_string($data[$metric['note_key']]) ? $data[$metric['note_key']] : null;

            return [
                'date' => $date->format('Y-m-d'), 'shown' => format_date($date), 'values' => $values, 'note' => $note, 'visit_id' => (int) $c->visit_id,
                'text' => implode('/', array_map(fn ($v) => $v === null ? '–' : rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'), $values)),
            ];
        })->filter()->values();
    }

    /** The change of the first line since the reading before the latest one. Shown as a number only: no judgement. */
    private function change(Collection $points, int $lines): ?array
    {
        if ($points->count() < 2) {
            return null;
        }
        $a = $points[$points->count() - 2]['values'][0] ?? null;
        $b = $points->last()['values'][0] ?? null;
        if ($a === null || $b === null) {
            return null;
        }
        $delta = round($b - $a, 2);

        return ['delta' => $delta, 'direction' => $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'same')];
    }
}
