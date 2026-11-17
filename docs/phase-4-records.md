# Phase 4: Patient medical records

A structured, small-clinic-friendly medical record for every patient: history, conditions, medications, clinical notes, prescriptions, private documents and a patient timeline. It reuses the existing `Patient` (no patient data is duplicated) and plugs in through the drop-in files of `docs/MODULE_CONTRACT.md`.

## What it does

Open a patient, then **Medical record** (button in the new "Medical alerts" card on the patient page; direct URL `/patients/{patient}/records`). Tabs:

| Tab | Content |
| --- | --- |
| Summary & history | Allergies (this *is* `patients.allergies`, edited here and audited), relevant medical history, previous surgeries, family history, other notes. A side panel shows blood group and emergency contact (both live on the patient), active conditions and current medications |
| Conditions | Existing conditions with status (active / chronic / resolved), diagnosed-on date, notes |
| Medications | Medicines the patient takes or took (dose, frequency, started / stopped, current flag). Stopping a medicine clears "current" |
| Notes & diagnosis | Doctor observation, visit note, clinical note or diagnosis; optionally linked to one of the patient's visits. Below them the existing visit fields (`visits.diagnosis`, `treatment_given`, `notes`) are shown read-only, so nothing is duplicated |
| Prescriptions | Header (date, doctor, visit, diagnosis, advice) plus any number of medicine lines; a printable page (browser print / save as PDF) reusing the clinic document header |
| Documents | PDF / JPG / PNG / WebP up to 10 MB (reports, X-rays, referrals, consent), private, opened or downloaded only through an authorized route |
| Timeline | Registration, appointments, visits, history updates, notes, prescriptions, documents, bills, payments, follow-ups, EMI. The same events also appear on the existing timeline of the patient page |

All forms are dialogs (`public/js/modules/records.js`); an invalid submit returns to the page with the dialog reopened and what was typed.

## Who sees what (decision, documented)

| | Admin | Doctor | Receptionist |
| --- | :-: | :-: | :-: |
| Allergies, blood group, emergency contact, "Medical alerts" card on the patient page | yes | yes | **yes** (already part of `patients.view`) |
| Registration and appointment events on the timeline | yes | yes (own appointments) | yes (needs `appointments.view`) |
| History, conditions, medications, notes, prescriptions, clinical timeline events (`records.view`) | yes | yes | **no** |
| Add / change history, conditions, medications, notes (`records.manage`) | yes | yes | no |
| Write prescriptions (`prescriptions.manage`) | yes | yes | no |
| See / upload / download documents (`records.documents`) | yes | yes | no |

* Doctors only reach patients they have treated (existing `Patient::visibleTo`), for every record route too.
* A clinical note, prescription or document can be edited or removed only by **its author or an admin**. Conditions, medications and the history text are shared facts any `records.manage` user may correct (every change is audited).
* A doctor always writes under their own doctor profile (the doctor field is forced server-side); admins may name the doctor.
* A clinic that wants its desk to scan reports can give the receptionist role `records.documents` (permissions are plain spatie rows).

## Tables (migrations `2026_12_04_1000NN_*`, additive)

All carry `organization_id`, `branch_id` (FK), `patient_id` (FK), `created_by`, `updated_by`.

| Table | Notes |
| --- | --- |
| `patient_medical_profiles` | one row per patient (unique `patient_id`): medical_history, surgical_history, family_history, notes |
| `patient_conditions` | name, status, diagnosed_on, notes, soft deletes |
| `patient_medications` | name, dosage, frequency, started_on, stopped_on, is_current, notes, soft deletes |
| `patient_clinical_notes` | type, title, body, noted_on, optional visit_id / doctor_id, soft deletes |
| `patient_prescriptions` + `patient_prescription_items` | header (prescribed_on, diagnosis, advice, visit_id, doctor_id, soft deletes) and lines (position, drug, dosage, frequency, duration, instructions) |
| `patient_documents` | category, title, document_date, path, original_name, mime, size, notes, optional visit_id, soft deletes |

Clinical history is never hard-deleted: "remove" soft-deletes (and, for documents, keeps the file on disk).
Allergies are **not** a new column: they stay on `patients.allergies`.

## Code map

* Enums: `ConditionStatus`, `ClinicalNoteType`, `DocumentCategory`.
* Models: `PatientMedicalProfile`, `PatientCondition`, `PatientMedication`, `PatientClinicalNote`, `PatientPrescription`, `PatientPrescriptionItem`, `PatientDocument`; trait `Concerns\IsPatientRecord` (BelongsToBranch + TracksUser + Auditable + `belongToPatient()`). Records always take the **patient's** branch and organization, never the signed-in user's current branch, so "All branches" mode cannot misfile them.
* Service: `PatientRecordService` (every write, the audit lines, upload handling, the alert summary); `RecordsTimelineSource` (timeline hook).
* Controllers (`App\Http\Controllers\Records`): `PatientRecordController`, `PatientConditionController`, `PatientMedicationController`, `PatientClinicalNoteController`, `PatientPrescriptionController`, `PatientDocumentController` (all thin, over `RecordsController`).
* Requests (`App\Http\Requests\Records`): `ProfileRequest`, `ConditionRequest`, `MedicationRequest`, `ClinicalNoteRequest`, `PrescriptionRequest`, `DocumentRequest`.
* Policy: new abilities on `PatientPolicy`: `viewRecords`, `manageRecords`, `managePrescriptions`, `viewDocuments`, `modifyRecord` (each also requires that the user may see the patient).
* Views: `resources/views/records/index.blade.php`, `records/partials/modals.blade.php`, `records/partials/patient-card.blade.php`, `records/prescription-print.blade.php`.
* Drop-ins: `routes/modules/records.php`, `database/seeders/permissions/records.php`, `config/audit_modules/records.php`, `config/timeline_modules/records.php`, `public/css/modules/records.css`, `public/js/modules/records.js`, `config/records.php`.

## Permissions

`records.view`, `records.manage`, `prescriptions.manage`, `records.documents`. Admin gets all; doctor gets all four; receptionist none (see the table above). After deploying run `php artisan db:seed --class=RolesAndPermissionsSeeder` (it only adds, it never removes custom grants).

## Routes (`records.*`, all under `patients/{patient}/records`)

`GET /` index (`records.view` or `records.documents`) · `PUT /profile` · `POST|PUT|DELETE /conditions[/{condition}]` · `POST|PUT|DELETE /medications[/{medication}]` · `POST|PUT|DELETE /notes[/{note}]` (`records.manage`) · `POST|PUT|DELETE /prescriptions[/{prescription}]` (`prescriptions.manage`) · `GET /prescriptions/{prescription}/print` (`records.view`) · `POST /documents` (throttled 30/min), `GET /documents/{document}[?download=1]`, `DELETE /documents/{document}` (`records.documents`).
Route middleware keeps out people with no record permission at all; the Policy then applies the per-patient rules. A record id in the URL must belong to the patient in the URL (404 otherwise).

## Security

* **Tenant / branch isolation:** `{patient}` resolves through the existing branch + organization scopes (another clinic or branch gets 404); every record model has the same global scopes; `visit_id` and `doctor_id` are validated with `branch_exists` / `org_exists` (and the visit must be this patient's).
* **Documents:** stored on a private disk (`config('records.disk')`, default `local` = `storage/app/private`) under `patient-records/{org}/{patient}/{uuid}.{ext}`; the extension and mime come from the **sniffed content** (not the client name), only PDF/JPEG/PNG/WebP are accepted, size limit `RECORDS_MAX_UPLOAD_KB` (default 10240). Served only by `records.documents.show` (authenticated, permitted, same patient / clinic / branch) with `nosniff`, `Cache-Control: private, no-store`; no public URL exists and the storage path is hidden from serialization. Opening or downloading a document writes a `viewed` / `downloaded` audit line.
* **Audit trail:** every create / update / delete of the six record types goes to `activity_logs` with old and new values (Auditable, same transaction), plus manual lines for what model events cannot express: allergy changes (`allergies updated`, old/new), prescription changes including their medicine lines, document access. Audit types registered via `config/audit_modules/records.php`.
* Validation in Form Requests, output escaped, mass-assignment protected (`patient_id`, `branch_id`, `organization_id`, path and size are never fillable).

## Timeline

`RecordsTimelineSource` is listed in `config/timeline_modules/records.php`. Registration and appointments are emitted for anyone who can already see them; history, conditions, medications, notes, prescriptions need `records.view`; documents need `records.documents`. Titles name the kind of entry, never the clinical text. **Seam for dental (Phase 2) and others:** add another class implementing `App\Contracts\PatientTimelineSource` in your own file in `config/timeline_modules/`; nothing here needs to change. On the records page money events (bills, payments, EMI) are hidden from users without `invoices.view`.

## Configuration

`RECORDS_DISK` (default `local`), `RECORDS_MAX_UPLOAD_KB` (default `10240`). For `php.ini` also check `upload_max_filesize` / `post_max_size`. Back up `storage/app/private/patient-records` together with the database.

## Tests

`tests/Feature/RecordsTest.php`: permissions per role, history/allergy CRUD with audit, conditions, medications, notes, prescriptions, document upload / download / forbidden access / disguised files / oversize / soft delete, author-only edits, timeline per role, front desk alert summary, doctor without a visit, validation round trip, **cross-organization and cross-branch isolation**, branch ownership in "All branches" mode.

## Known limits

* Not a full EMR: no ICD codes, vitals charts, lab orders, e-signature or drug database / interaction checks; prescription lines are free text.
* Records are not visible in the patient portal.
* The audit log stores the clinical text of old/new values (admin-only screen). A clinic that does not want that should not give staff `audit.view`.
* Reading a record (other than a document) is not logged.
* Uploaded files are not virus scanned; they are restricted to PDF/images and served with `nosniff`.
* The browser-side dialogs need the CDN-loaded jQuery/Bootstrap like the rest of the app.
