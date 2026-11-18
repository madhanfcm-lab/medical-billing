# Consultations and specialty templates (agent B-1)

Template-driven consultation engine on the shared visit workflow, plus the physiotherapy therapy plan/session tracker. Implements PLAN section 5.

## What each specialty gets (labels exactly as in PLAN section 5)
| Specialty | Template | Label |
| --- | --- | --- |
| General Medicine | vitals with automatic BMI, optional blood sugar, complaint, history, examination, diagnosis, advice, plan, follow-up date (creates a follow-up) ; prescriptions are the Phase 4 records, shown beside the form | Structured template |
| Physiotherapy | assessment (region, side, pain at rest/activity, ROM + strength lines, functional limits, goals) + therapy plan and sessions + pain-progress chart | Structured template + tracker |
| Eye care | acuity (unaided/glasses/pinhole R/L), refraction, IOP, slit-lamp, fundus, diagnosis, spectacle prescription with its own print page | Structured template |
| Dermatology | complaint and duration, site, morphology, diagnosis, plan, repeating procedure log; photos stay in the Phase 4 clinical documents (link only) | Structured template |
| ENT, Orthopaedics, Paediatrics, Gynaecology, Custom | complaint, history, examination, diagnosis, plan | Basic template (extensible) (not a full module) |
| Dental | none (its own module) | Full module |

## Adding or changing a template
Drop `config/consultation_templates/<specialty key>.php` (keys: `general_medicine`, `eye_care`, `ent`, ...). That file wins over `basic.php`. Keys of a definition are documented in `App\Services\Consultation\ConsultationTemplate` (type text/textarea/number/integer/select/date/rows/computed, unit, min, max, step, decimals, maxlength, options, required (enforced when finalizing), required_with, lt, pair (stores `key_r`/`key_l`), min_date/max_date, creates_follow_up, rows). **Raise `version` when a field is removed or renamed**: each record stores `template_key` and `template_version`; fields the current template no longer knows are shown under "Recorded under an earlier template", so old records stay readable. No code changes, no migration.

## Tables
- `visit_consultations` (`2027_01_04_100001`): organization_id, branch_id, visit_id, patient_id, doctor_id, specialty, template_key, template_version, `data` JSON, status (draft/final), finalized_at/by, follow_up_id; unique (visit_id, specialty). Shared tables untouched.
- `therapy_plans`, `therapy_sessions` (`2027_01_04_100002`): plan (title, region, diagnosis, goals, planned_sessions, start_date, status active/completed/cancelled); session (session_no unique per plan, date, pain_before/after 0-10, modalities JSON, exercises, notes).
`down()` drops them (data recorded after go-live is lost: restore a backup instead).

## Code
Models `VisitConsultation`, `TherapyPlan`, `TherapySession` (BelongsToBranch, TracksUser, Auditable; audit types in `config/audit_modules/consultations.php`). Services in `app/Services/Consultation`: `ConsultationTemplates` (finds a template), `ConsultationTemplate`, `ConsultationValidator` (builds every rule from the definition), `ConsultationService` (panel, save draft/final under a lock, reopen, follow-up through `FollowUpService`), `TherapyService`, `ConsultationTimelineSource`. Requests `Consultations/SaveConsultationRequest`, `Therapy/*`. Policies `VisitConsultationPolicy`, `TherapyPlanPolicy`. Controllers in `Controllers/Consultations`.

## Routes (`routes/modules/consultations.php`)
`visits/{visit}/consultations/{specialty}` GET show, POST save (action=draft|final), POST reopen, GET print, pdf, spectacle (eye). `therapy-plans` (index), `patients/{patient}/therapy-plans[/{plan}]` show/store/update/status and `sessions` store/update. A specialty the clinic has not enabled (or without a template, or unknown) answers 404; therapy routes sit behind `EnsureSpecialty:physiotherapy`.

## Permissions
`consultations.view`, `consultations.manage`: admin all; doctor both, on their own visits only (VisitPolicy); receptionist none (same as medical records). A final consultation is locked; admin or the finalizer reopens it (audited as "reopened").

## Menu and panel
`config/nav/consultations.php`: "Therapy plans" (only when Physiotherapy is enabled). `visits/show` has one `@include('consultations.panel')`: one row per enabled specialty with a template (start / continue / open / print). The forms are full pages, not inline in the visit page.

## Known limits
Not a full EMR; no consultation list screen; no deletion of consultations or sessions; a clinic that later disables a specialty keeps its records but cannot open them; photos are linked, not embedded; the audit trail stores the consultation JSON (clinical text) in `activity_logs` like other clinical audit entries.
