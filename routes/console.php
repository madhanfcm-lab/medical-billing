<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Flags unpaid instalments past their due date (lists and dashboard also compute this live).
Schedule::command('emi:mark-overdue')->dailyAt('00:10')->withoutOverlapping();

// Follow-ups nobody actioned before today become "Missed".
Schedule::command('followups:mark-missed')->dailyAt('00:15')->withoutOverlapping();

// Phase 6: recurring expenses that fell due are created (as "submitted") for approval. Idempotent.
Schedule::command('expenses:generate-recurring')->dailyAt('00:20')->withoutOverlapping();

// Website visit records are kept for just over a year.
Schedule::command('website:prune-visits')->dailyAt('02:30')->withoutOverlapping();

// The clinic's Google rating and reviews are read again every morning (only when a Google key and Place ID are set).
Schedule::command('website:sync-google')->dailyAt('03:10')->withoutOverlapping();
