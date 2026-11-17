<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Patient;
use App\Models\PatientClinicalNote;
use App\Models\PatientCondition;
use App\Models\PatientDocument;
use App\Models\PatientMedicalProfile;
use App\Models\PatientMedication;
use App\Models\PatientPrescription;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * All the rules of the patient medical record (Phase 4): history, conditions, medications, clinical notes, prescriptions
 * and documents. Every write happens in a transaction together with its audit entry. Records always take the patient's own
 * clinic and branch, never the signed-in user's current branch, so "All branches" mode cannot misfile anything.
 */
class PatientRecordService
{
    private const PROFILE_FIELDS = ['medical_history', 'surgical_history', 'family_history', 'notes'];

    // ───────── Summary for the patient page ─────────

    /**
     * What the patient page may show about medical alerts. Everybody who can open the patient sees allergies, blood group and the
     * emergency contact (they are on the patient already); conditions and medications only for people who may read medical records.
     *
     * @return array{conditions: Collection, medications: Collection, clinical: bool}
     */
    public function alertSummary(Patient $patient, User $user): array
    {
        $clinical = $user->can('viewRecords', $patient);

        return [
            'clinical' => $clinical,
            'conditions' => $clinical ? PatientCondition::query()->where('patient_id', $patient->id)->where('status', '!=', 'resolved')->orderBy('name')->limit(10)->get(['id', 'name', 'status']) : collect(),
            'medications' => $clinical ? PatientMedication::query()->where('patient_id', $patient->id)->current()->orderBy('name')->limit(10)->get(['id', 'name', 'dosage']) : collect(),
        ];
    }

    // ───────── History and allergies ─────────

    /** @param  array<string, mixed>  $data  medical_history, surgical_history, family_history, notes and allergies (kept on the patient) */
    public function saveProfile(Patient $patient, array $data): PatientMedicalProfile
    {
        return DB::transaction(function () use ($patient, $data) {
            $profile = PatientMedicalProfile::query()->where('patient_id', $patient->id)->first()
                ?? (new PatientMedicalProfile)->belongToPatient($patient);
            $profile->fill(array_intersect_key($data, array_flip(self::PROFILE_FIELDS)));
            $profile->save();

            // Allergies stay on the patient (the banner and the front desk read them there); changing them is audited here.
            if (array_key_exists('allergies', $data)) {
                $new = $this->blank($data['allergies']);
                $old = $this->blank($patient->allergies);
                if ($new !== $old) {
                    $patient->allergies = $new;
                    $patient->save();
                    $this->audit($profile, 'allergies updated', ['allergies' => $old], ['allergies' => $new]);
                }
            }

            return $profile;
        });
    }

    // ───────── Conditions and medications ─────────

    /** @param  array<string, mixed>  $data */
    public function saveCondition(Patient $patient, ?PatientCondition $condition, array $data): PatientCondition
    {
        $condition ??= (new PatientCondition)->belongToPatient($patient);
        $condition->fill($data)->save();

        return $condition;
    }

    public function deleteCondition(PatientCondition $condition): void
    {
        $condition->delete();
    }

    /** @param  array<string, mixed>  $data */
    public function saveMedication(Patient $patient, ?PatientMedication $medication, array $data): PatientMedication
    {
        // A stopped medicine is no longer "current", whatever the checkbox says.
        if (! empty($data['stopped_on'])) {
            $data['is_current'] = false;
        }
        $medication ??= (new PatientMedication)->belongToPatient($patient);
        $medication->fill($data)->save();

        return $medication;
    }

    public function deleteMedication(PatientMedication $medication): void
    {
        $medication->delete();
    }

    // ───────── Clinical notes ─────────

    /** @param  array<string, mixed>  $data */
    public function saveNote(Patient $patient, ?PatientClinicalNote $note, array $data): PatientClinicalNote
    {
        $note ??= (new PatientClinicalNote)->belongToPatient($patient);
        $note->fill($data)->save();

        return $note;
    }

    public function deleteNote(PatientClinicalNote $note): void
    {
        $note->delete();
    }

    // ───────── Prescriptions ─────────

    /**
     * @param  array<string, mixed>  $data  header fields plus `items` (drug, dosage, frequency, duration, instructions)
     */
    public function savePrescription(Patient $patient, ?PatientPrescription $rx, array $data): PatientPrescription
    {
        $items = $this->cleanItems($data['items'] ?? []);
        if ($items === []) {
            throw ValidationException::withMessages(['items' => __('Add at least one medicine.')]);
        }

        return DB::transaction(function () use ($patient, $rx, $data, $items) {
            $isNew = $rx === null;
            $rx ??= (new PatientPrescription)->belongToPatient($patient);
            $before = $isNew ? null : $this->prescriptionSnapshot($rx->loadMissing('items'));

            $rx->fill($data);
            $rx->save();
            $rx->items()->delete();
            $rx->items()->createMany($items);
            $rx->unsetRelation('items');

            $after = $this->prescriptionSnapshot($rx);
            if ($isNew) {
                $this->audit($rx, 'created', null, $after);
            } elseif ($before !== $after) {
                $this->audit($rx, 'updated', $before, $after);
            }

            return $rx;
        });
    }

    public function deletePrescription(PatientPrescription $rx): void
    {
        DB::transaction(function () use ($rx) {
            $this->audit($rx, 'deleted', $this->prescriptionSnapshot($rx->loadMissing('items')), null);
            $rx->delete();
        });
    }

    // ───────── Documents ─────────

    /** @param  array<string, mixed>  $data  category, title, document_date, visit_id, notes */
    public function storeDocument(Patient $patient, UploadedFile $file, array $data): PatientDocument
    {
        $mime = (string) $file->getMimeType();   // sniffed from the file's content, not the name or the browser's claim
        $extension = config('records.allowed_mimes')[$mime] ?? null;
        if ($extension === null) {
            throw ValidationException::withMessages(['file' => __('Only PDF, JPG, PNG or WebP files can be attached.')]);
        }

        $disk = Storage::disk(config('records.disk'));
        $directory = 'patient-records/'.$patient->organization_id.'/'.$patient->id;
        $name = Str::uuid()->toString().'.'.$extension;
        $path = $disk->putFileAs($directory, $file, $name);
        if ($path === false) {
            throw ValidationException::withMessages(['file' => __('The file could not be saved. Please try again.')]);
        }

        try {
            return DB::transaction(function () use ($patient, $file, $data, $path, $mime) {
                $doc = (new PatientDocument)->belongToPatient($patient);
                $doc->fill($data);
                $doc->path = $path;
                $doc->original_name = $this->safeName($file->getClientOriginalName(), (string) $path);
                $doc->mime = $mime;
                $doc->size = (int) $file->getSize();
                $doc->save();

                return $doc;
            });
        } catch (\Throwable $e) {
            $disk->delete($path);   // no orphan files if the row could not be written

            throw $e;
        }
    }

    /** Documents are soft-deleted and the file is kept: clinical papers are never destroyed by a click. */
    public function deleteDocument(PatientDocument $doc): void
    {
        $doc->delete();
    }

    /** Leave a trace that somebody opened a document (who, when, from where). */
    public function logAccess(PatientDocument $doc, bool $download): void
    {
        $this->audit($doc, $download ? 'downloaded' : 'viewed', null, null);
    }

    // ───────── helpers ─────────

    /** @return list<array<string, mixed>> only the lines that name a medicine, numbered from 1 */
    private function cleanItems(mixed $rows): array
    {
        $result = [];
        $i = 0;
        foreach (array_values((array) $rows) as $row) {
            $drug = trim((string) ($row['drug'] ?? ''));
            if ($drug === '') {
                continue;
            }
            $result[] = [
                'position' => ++$i, 'drug' => $drug,
                'dosage' => $this->blank($row['dosage'] ?? null), 'frequency' => $this->blank($row['frequency'] ?? null),
                'duration' => $this->blank($row['duration'] ?? null), 'instructions' => $this->blank($row['instructions'] ?? null),
            ];
        }

        return $result;
    }

    private function blank(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function prescriptionSnapshot(PatientPrescription $rx): array
    {
        return [
            'prescribed_on' => $rx->prescribed_on?->toDateString(), 'diagnosis' => $rx->diagnosis, 'advice' => $rx->advice,
            'visit_id' => $rx->visit_id, 'doctor_id' => $rx->doctor_id, 'items' => $rx->itemsSnapshot(),
        ];
    }

    private function safeName(string $name, string $fallbackPath): string
    {
        $name = preg_replace('/[^\p{L}\p{N}\s._()\-]/u', '_', basename(str_replace('\\', '/', $name))) ?? '';
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');

        return $name === '' ? basename($fallbackPath) : Str::limit($name, 150, '');
    }

    /** One audit line for a change the model events cannot describe (allergies, prescription lines, document access). */
    private function audit(Model $subject, string $event, ?array $old, ?array $new): void
    {
        $alias = $subject->getMorphClass();
        $label = $subject->auditLabel();
        $type = ActivityLog::types()[$alias] ?? $alias;

        ActivityLog::create([
            'user_id' => Auth::id(),
            'event' => $event,
            'subject_type' => $alias,
            'subject_id' => $subject->getKey(),
            'subject_label' => mb_substr($label, 0, 150),
            'description' => "{$type} {$label} {$event}",
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
            'impersonated_by' => request()->hasSession() ? request()->session()->get('impersonator_id') : null,
            'created_at' => now(),
            'branch_id' => $subject->branch_id,
            'organization_id' => $subject->organization_id,
        ]);
    }
}
