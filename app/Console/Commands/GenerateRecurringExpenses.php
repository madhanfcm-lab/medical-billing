<?php

namespace App\Console\Commands;

use App\Services\ExpenseRecurringService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class GenerateRecurringExpenses extends Command
{
    protected $signature = 'expenses:generate-recurring {--date= : Generate what is due on or before this date (Y-m-d), default today}';

    protected $description = 'Create the recurring expenses that have fallen due (as submitted, awaiting approval). Safe to run repeatedly.';

    public function handle(ExpenseRecurringService $service): int
    {
        $asOf = $this->option('date') ? Carbon::createFromFormat('Y-m-d', $this->option('date'))->startOfDay() : today();
        $made = $service->generateDue($asOf);
        $this->info("{$made} recurring expense(s) created up to ".$asOf->toDateString().'.');

        return self::SUCCESS;
    }
}
