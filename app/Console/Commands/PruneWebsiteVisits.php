<?php

namespace App\Console\Commands;

use App\Models\WebsiteEvent;
use App\Models\WebsiteVisit;
use Illuminate\Console\Command;

class PruneWebsiteVisits extends Command
{
    protected $signature = 'website:prune-visits {--days=400 : keep this many days}';

    protected $description = 'Delete website visit and tap records older than the retention period';

    public function handle(): int
    {
        $cutoff = now()->subDays(max(30, (int) $this->option('days')));
        $visits = WebsiteVisit::query()->withoutGlobalScope('organization')->where('visited_at', '<', $cutoff)->delete();
        $events = WebsiteEvent::query()->withoutGlobalScope('organization')->where('occurred_at', '<', $cutoff)->delete();
        $this->info("Removed {$visits} visits and {$events} taps older than {$cutoff->format('d-m-Y')}.");

        return self::SUCCESS;
    }
}
