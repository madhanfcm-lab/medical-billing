<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\Setting;
use App\Services\GooglePlaces;
use Illuminate\Console\Command;

class SyncGoogleReviews extends Command
{
    protected $signature = 'website:sync-google';

    protected $description = "Refresh each clinic's Google rating and reviews from its Google Business listing";

    public function handle(GooglePlaces $google): int
    {
        if (! $google->configured()) {
            $this->line('GOOGLE_PLACES_API_KEY is not set: nothing to do.');

            return self::SUCCESS;
        }

        foreach (Organization::query()->where('is_active', true)->get() as $org) {
            if (blank(Setting::get('site_google_place_id', null, $org->id))) {
                continue;
            }
            try {
                $data = $google->sync($org->id);
                $this->info("{$org->name}: {$data['rating']} from {$data['count']} reviews.");
            } catch (\Throwable $e) {
                $this->error("{$org->name}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
