<?php

namespace App\Services;

use App\Enums\EnquiryStatus;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Enquiry;
use App\Models\Patient;
use App\Support\CurrentBranch;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Enquiries from the website, the phone or the front desk, and what happens to them. */
class EnquiryService
{
    public function __construct(private readonly PatientService $patients) {}

    /**
     * Save a new enquiry in the given branch. The same person asking twice within a few minutes (a double click, a retry)
     * is the same enquiry.
     *
     * @param  array<string, mixed>  $data
     */
    public function capture(array $data, Branch $branch, string $source = 'website', ?string $ip = null): Enquiry
    {
        $current = app(CurrentBranch::class);
        $hadContext = $current->resolved();
        if (! $hadContext) {
            $current->set($branch, $branch);   // a visitor to the website is not signed in: work inside the chosen branch
        }

        try {
            $name = trim((string) $data['name']);

            $recent = Enquiry::query()->where('phone', $data['phone'])->whereRaw('lower(trim(name)) = ?', [mb_strtolower($name)])
                ->where('created_at', '>=', now()->subMinutes(10))->latest('id')->first();
            if ($recent) {
                return $recent;
            }

            $enquiry = new Enquiry([
                'name' => $name, 'phone' => $data['phone'], 'email' => $data['email'] ?? null, 'treatment' => $data['treatment'] ?? null,
                'preferred_date' => $data['preferred_date'] ?? null, 'time_slot' => $data['time_slot'] ?? null,
                'message' => $data['message'] ?? null, 'source' => $source, 'status' => EnquiryStatus::New, 'ip' => $ip,
            ]);
            $enquiry->branch_id = $branch->id;
            $enquiry->organization_id = $branch->organization_id;
            $enquiry->save();

            return $enquiry;
        } finally {
            if (! $hadContext) {
                $current->clear();
            }
        }
    }

    /** Someone rang or messaged them. */
    public function contacted(Enquiry $enquiry, ?string $note = null): Enquiry
    {
        $this->assertOpen($enquiry);
        $enquiry->forceFill(['status' => EnquiryStatus::Contacted, 'contacted_at' => now(), 'contacted_by' => auth()->id()]);
        $this->appendNote($enquiry, $note);
        $enquiry->save();

        return $enquiry;
    }

    public function close(Enquiry $enquiry, string $reason): Enquiry
    {
        $this->assertOpen($enquiry);
        $enquiry->forceFill(['status' => EnquiryStatus::Closed, 'closed_reason' => $reason])->save();

        return $enquiry;
    }

    public function reopen(Enquiry $enquiry): Enquiry
    {
        if ($enquiry->status !== EnquiryStatus::Closed) {
            throw ValidationException::withMessages(['status' => __('Only a closed enquiry can be re-opened.')]);
        }
        $enquiry->forceFill(['status' => EnquiryStatus::New, 'closed_reason' => null])->save();

        return $enquiry;
    }

    public function addNote(Enquiry $enquiry, string $note): Enquiry
    {
        $this->appendNote($enquiry, $note);
        $enquiry->save();

        return $enquiry;
    }

    /**
     * Get ready to book: the person becomes a patient of this branch if they are not one already (matched on mobile number
     * and name, so a family sharing a number stays separate), and the enquiry remembers who.
     */
    public function patientFor(Enquiry $enquiry): Patient
    {
        return DB::transaction(function () use ($enquiry) {
            $patient = $enquiry->patient_id ? Patient::withTrashed()->find($enquiry->patient_id) : null;
            $patient ??= Patient::query()->where('phone', $enquiry->phone)->whereRaw('lower(trim(name)) = ?', [mb_strtolower(trim($enquiry->name))])->first()
                ?? $this->patients->create(['name' => $enquiry->name, 'phone' => $enquiry->phone, 'email' => $enquiry->email, 'gender' => 'other']);

            $enquiry->forceFill(['patient_id' => $patient->id])->save();

            return $patient;
        });
    }

    /** The appointment was made: the enquiry is done with. */
    public function booked(Enquiry $enquiry, Appointment $appointment): Enquiry
    {
        $enquiry->forceFill(['status' => EnquiryStatus::Booked, 'appointment_id' => $appointment->id, 'patient_id' => $appointment->patient_id, 'contacted_at' => $enquiry->contacted_at ?? now(), 'contacted_by' => $enquiry->contacted_by ?? auth()->id()])->save();

        return $enquiry;
    }

    private function assertOpen(Enquiry $enquiry): void
    {
        if (! $enquiry->status->isOpen()) {
            throw ValidationException::withMessages(['status' => 'This enquiry is already '.strtolower($enquiry->status->label()).'.']);
        }
    }

    private function appendNote(Enquiry $enquiry, ?string $note): void
    {
        if (! filled($note)) {
            return;
        }
        $line = now()->format('d-m-Y H:i').' · '.(auth()->user()?->name ?? 'System').': '.trim($note);
        $enquiry->notes = trim($enquiry->notes."\n".$line);
    }
}
