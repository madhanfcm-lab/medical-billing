<?php

namespace App\Console\Commands;

use App\Services\ExpenseCategoryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SeedExpenseCategories extends Command
{
    protected $signature = 'expenses:seed-categories';

    protected $description = 'Give every clinic the default expense categories it is missing (idempotent: never duplicates or changes existing ones).';

    public function handle(ExpenseCategoryService $service): int
    {
        $added = 0;
        foreach (DB::table('organizations')->pluck('id') as $id) {
            $added += $service->seedDefaults((int) $id);
        }
        $this->info("{$added} categor".($added === 1 ? 'y' : 'ies').' added.');

        return self::SUCCESS;
    }
}
