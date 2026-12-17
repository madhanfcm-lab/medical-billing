<?php

namespace App\PaisaPilot;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Housekeeping of the module's own tables: 90 days of history and events, abandoned uploads, dead tokens. */
class PruneCommand extends Command
{
    protected $signature = 'paisapilot:prune';

    protected $description = 'Remove expired Paisa Pilot history, events, uploads and tokens';

    public function handle(): int
    {
        DB::table('pp_history')->where('created_at', '<', now()->subDays(90))->delete();
        DB::table('pp_security_events')->where('created_at', '<', now()->subDays(90))->delete();
        DB::table('pp_tokens')->where('expires_at', '<', now())->delete();
        $ids = DB::table('pp_imports')->where('expires_at', '<', now())->pluck('id');
        DB::table('pp_import_chunks')->whereIn('import_id', $ids)->delete();
        DB::table('pp_imports')->whereIn('id', $ids)->delete();

        DB::table('pp_notifications')->where('created_at', '<', now()->subDays(90))->delete();
        DB::table('pp_invitations')->where('expires_at', '<', now()->subDays(30))->delete();

        return self::SUCCESS;
    }
}
