<?php

namespace App\Services;

use App\Models\Enquiry;
use App\Models\WebsiteEvent;
use App\Models\WebsiteVisit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The numbers on Website → Visitors, for one clinic over a period. Crawlers are kept apart from people. */
class WebsiteAnalytics
{
    public function __construct(private readonly int $organizationId, private readonly Carbon $from, private readonly Carbon $to) {}

    public static function forRange(int $organizationId, ?string $range, ?string $from = null, ?string $to = null): self
    {
        $end = today()->endOfDay();
        [$a, $b] = match ($range) {
            'today' => [today(), $end],
            '30' => [today()->subDays(29), $end],
            '90' => [today()->subDays(89), $end],
            'custom' => [filled($from) ? Carbon::parse($from)->startOfDay() : today()->subDays(6), filled($to) ? Carbon::parse($to)->endOfDay() : $end],
            default => [today()->subDays(6), $end],
        };

        return new self($organizationId, $a->copy()->startOfDay(), $b->copy());
    }

    public function from(): Carbon
    {
        return $this->from;
    }

    public function to(): Carbon
    {
        return $this->to;
    }

    /** All visits in the period for this clinic. */
    public function visits(bool $bots = false, bool $withStaff = false): Builder
    {
        return WebsiteVisit::query()->where('organization_id', $this->organizationId)->whereBetween('visited_at', [$this->from, $this->to])->where('is_bot', $bots)
            ->when(! $withStaff, fn ($q) => $q->where('is_staff', false));
    }

    /** @return array<string, int|string|null> */
    public function summary(): array
    {
        $people = $this->visits();
        $events = WebsiteEvent::query()->where('organization_id', $this->organizationId)->whereBetween('occurred_at', [$this->from, $this->to]);

        return [
            'views' => (clone $people)->count(),
            'visitors' => (clone $people)->distinct('visitor_hash')->count('visitor_hash'),
            'crawler_hits' => $this->visits(true)->count(),
            'enquiries' => Enquiry::query()->withoutGlobalScopes()->where('organization_id', $this->organizationId)->where('source', 'website')->whereBetween('created_at', [$this->from, $this->to])->count(),
            'calls' => (clone $events)->where('type', 'call')->count(),
            'whatsapp' => (clone $events)->where('type', 'whatsapp')->count(),
            'directions' => (clone $events)->where('type', 'directions')->count(),
            'top_source' => (clone $people)->selectRaw('source, count(*) as n')->groupBy('source')->orderByDesc('n')->value('source'),
        ];
    }

    /** One entry per day, with the days nobody came as zero so the chart has no gaps. @return array{labels: list<string>, views: list<int>, visitors: list<int>} */
    public function daily(): array
    {
        $rows = $this->visits()->selectRaw('date(visited_at) as d, count(*) as views, count(distinct visitor_hash) as visitors')->groupBy('d')->get()->keyBy('d');
        $labels = $views = $visitors = [];
        for ($day = $this->from->copy()->startOfDay(); $day->lte($this->to); $day->addDay()) {
            $row = $rows->get($day->toDateString());
            $labels[] = $day->format('d-m');
            $views[] = (int) ($row->views ?? 0);
            $visitors[] = (int) ($row->visitors ?? 0);
        }

        return compact('labels', 'views', 'visitors');
    }

    /** @return Collection<int, object{label: string, n: int}> */
    public function topPages(int $limit = 8): Collection
    {
        return $this->visits()->selectRaw('path as label, count(*) as n')->groupBy('path')->orderByDesc('n')->limit($limit)->get();
    }

    /** @return Collection<int, object{label: string, n: int}> */
    public function sources(): Collection
    {
        return $this->visits()->selectRaw('source as label, count(*) as n')->groupBy('source')->orderByDesc('n')->get();
    }

    /** @return Collection<int, object{label: string, n: int}> */
    public function devices(): Collection
    {
        return $this->visits()->selectRaw('device as label, count(*) as n')->groupBy('device')->orderByDesc('n')->get();
    }

    /** @return Collection<int, object{label: string, n: int}> */
    public function crawlers(): Collection
    {
        return $this->visits(true)->selectRaw('bot_name as label, count(*) as n')->groupBy('bot_name')->orderByDesc('n')->limit(8)->get();
    }
}
