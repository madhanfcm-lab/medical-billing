<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Services\SpecialtyService;
use Illuminate\Console\Command;

/** Read-only: prints every organization still waiting for a specialty review, with the evidence the backfill found. */
class SpecialtyBackfillReport extends Command
{
    protected $signature = 'specialty:backfill-report';

    protected $description = 'List clinics whose specialty is an unconfirmed suggestion (read-only; changes nothing)';

    public function handle(SpecialtyService $specialties): int
    {
        $pending = $specialties->pendingReview();
        $this->info($pending->count().' clinic(s) need specialty review.');

        if ($pending->isEmpty()) {
            return self::SUCCESS;
        }

        $rows = $pending->map(function (Organization $o) use ($specialties) {
            $e = $specialties->evidence($o);

            return [
                $o->id, $o->name, $o->primarySpecialty()?->label() ?? '-', $e['dental_records'],
                $e['dental_doctors'].'/'.$e['dental_departments'].'/'.$e['dental_services'].'/'.$e['dental_treatments'],
                $e['doctors'], $e['services'], $e['patients'], $e['invoices'], implode(', ', $e['hints']) ?: '-',
            ];
        })->all();

        $this->table(['ID', 'Clinic', 'Suggested', 'Dental records', 'Dental-looking doctors/depts/services/treatments', 'Doctors', 'Services', 'Patients', 'Bills', 'Hints'], $rows);
        $this->line('Dental stays available to these clinics until a super admin confirms a specialty.');

        return self::SUCCESS;
    }
}
