<?php

namespace App\Services;

use App\Support\CurrentBranch;
use Illuminate\Support\Facades\DB;

/**
 * Issues gap-free, never-duplicated document numbers (UHID, invoice, receipt).
 *
 * A sequence row per (type, year) is locked with SELECT ... FOR UPDATE inside a
 * transaction, so two concurrent requests are serialised and can never get the
 * same number. When called inside a caller's transaction the lock is held until
 * that outer transaction commits, which is what we want.
 */
class NumberGenerator
{
    public function next(string $type, string $prefix, ?int $year = null): string
    {
        $year ??= now()->year;
        $org = app(CurrentBranch::class)->organizationWriteId();   // every customer counts from 1 on its own

        return DB::transaction(function () use ($type, $prefix, $year, $org) {
            // Lock the counter row FIRST and only create it when it is missing. Creating it before locking makes MySQL (InnoDB) take a
            // shared lock on the existing row, and two requests that each hold one then deadlock trying to upgrade to an exclusive lock.
            $find = fn () => DB::table('number_sequences')
                ->where('organization_id', $org)->where('type', $type)->where('year', $year)
                ->lockForUpdate()->first();

            $row = $find();
            if ($row === null) {
                DB::table('number_sequences')->insertOrIgnore(['organization_id' => $org, 'type' => $type, 'year' => $year, 'last_number' => 0]);
                $row = $find();
            }

            $next = $row->last_number + 1;
            DB::table('number_sequences')->where('id', $row->id)->update(['last_number' => $next]);

            return sprintf('%s-%d-%05d', $prefix, $year, $next);
        });
    }
}
