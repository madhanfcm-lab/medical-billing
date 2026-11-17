# PHASE 2: Dental Treatment Management
Module prefix: `dental` · tables `dental_*` · permissions `dental.view`, `dental.manage`, `dental.files` · routes under `patients/{patient}/dental/...` and `dental/...` (route names `dental.*`) · migrations `2026_12_02_1000NN_*` · docs `docs/phase-2-dental.md` · module files named `dental`.
Wave 1 (parallel with phases 3, 4, 5, 8). Phase 4 (medical records) also adds patient-page/timeline entries and clinical attachments in parallel: use your own tables and do not share classes with it.

**Objective:** a professional dental treatment management module connected to patients, visits and billing.

Features
1. Interactive dental tooth chart. FDI two-digit numbering; permanent and primary teeth where appropriate; each tooth displayed separately; select a tooth; record tooth conditions, missing teeth, existing restorations, planned treatments, completed treatments; display treatment history.
Treatment planning: create treatment plans for patients; multiple procedures per plan, each optionally tied to specific teeth; description; estimated price; discount where supported; priority; statuses pending / planned / in-progress / completed; multi-visit plans; treatment dates; responsible doctor; authorized staff can update status.
Clinical documentation: treatment notes, diagnosis notes, procedure notes, before/after photographs, X-ray attachments, consent records, treatment history.
Billing integration: approved treatments can be added to existing invoices; **reuse existing invoice calculation and payment services** (`InvoiceService`/`InvoiceCalculator`); avoid duplicate charges (a plan item can be billed once; keep the link); preserve invoice immutability rules; never modify financial totals outside the existing billing architecture.
Security: protect patient clinical records; permissions + policies; organization and branch isolation; validate uploaded file types and sizes; store private clinical attachments on a private disk; **no public URLs** to private files (authorized download route only).
Testing: tooth chart data, treatment creation, updates, multi-visit plans, invoice integration, attachment authorization, cross-tenant access prevention, permission checks.

**Acceptance:** a doctor can open a patient, view the dental chart, create a treatment plan, track each procedure and connect completed treatments to billing.

Hints: the chart can be an SVG/CSS tooth grid rendered from data (no JS framework); tooth conditions as an enum; keep chart state derived from recorded findings per tooth (append-only history where it matters). Add a "Dental" entry to the patient page (a tab/link: one surgical edit to `resources/views/patients/show.blade.php`) and timeline events via `config/timeline_modules/dental.php`. Doctors may manage their own patients' dental records; receptionist view-only (decide and document); admin all. Estimated prices are in paise-safe decimals.
