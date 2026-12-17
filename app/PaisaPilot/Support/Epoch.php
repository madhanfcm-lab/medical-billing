<?php

namespace App\PaisaPilot\Support;

use Illuminate\Support\Facades\DB;

/** A phone must name the copy it is writing to, so data deleted online is never silently uploaded again. */
class Epoch
{
    /** Call inside the writing transaction. */
    public static function require(int $userId, mixed $sent): void
    {
        $current = (int) DB::table('pp_users')->where('id', $userId)->lockForUpdate()->value('data_epoch');
        if ($sent !== $current) {
            throw new PpException(409, 'data_epoch_mismatch', 'The online copy was deleted since this phone last synced.', ['dataEpoch' => $current]);
        }
    }
}
