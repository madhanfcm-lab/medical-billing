# Phase 2: Dental Treatment Management

A dental module that plugs into patients, visits and billing through the drop-in files in `docs/MODULE_CONTRACT.md`. Prefix `dental`.

## What it does

1. **Interactive tooth chart** (`/patients/{patient}/dental`). FDI two-digit numbering: 32 permanent teeth (11-48) and 20 primary teeth (51-85), each drawn as its own SVG button (incisor, canine, premolar, molar outlines; upper roots up, lower roots down). Primary teeth sit in a separate section behind a switch (on by default for patients under 13 or with primary-tooth records). Click a tooth to open a side panel with its current condition, its treatments (planned and done, linked to the plan), its full finding history, a "record a finding" form and a "plan treatment for this tooth" shortcut. Colours show the current condition; a blue dot means treatment planned, a green dot treated; a crossed, dashed tooth is missing.
2. **Findings are append-only history.** The chart is *derived*: the newest non-voided finding of a tooth is its current condition (healthy, caries, filling, crown, root canal, implant, bridge, sealant, fractured, impacted, missing, other; optional surfaces M/D/O/B/L). A mistake is **voided** (kept, struck through, with reason and who) and the previous state returns. Nothing is edited or deleted.
3. **Treatment plans** (`/dental/plans` list, `/patients/{patient}/dental/plans/{plan}`). A plan has a title, diagnosis, notes, responsible doctor, start and target dates and any number of procedures. Each procedure has a service from the price list, description, zero or more teeth (chosen on a chart picker), priority (low/normal/high/urgent), estimated price, discount (fixed rupees, at most the price), planned date, optional own doctor, and a status: **pending approval, planned, in progress, completed, cancelled**. Completing records the date and optionally the visit it was done in, so a plan naturally spans several visits. The **plan's status is derived** from its procedures (all completed = completed; any started or completed = in progress; any planned = planned; all cancelled = cancelled) so it can never disagree with them. "Cancel remaining" cancels every open, unbilled procedure and keeps finished and billed work.
4. **Clinical documentation.** Treatment, diagnosis and procedure notes (optionally tied to a tooth, plan and visit). Files: X-ray, before / after photo, clinical photo, other document, and **consent records** (who consented and when; a file is optional for consent, required for everything else).
5. **Billing.** Approved procedures (planned, in progress or completed, i.e. not pending or cancelled) are ticked in a "ready to bill" panel (patient dental page and plan page) and turned into **one new invoice** by `DentalBillingService`, which calls the existing `InvoiceService::create` (so `InvoiceCalculator`, number series, GST per service, status rules and audit all apply). Each procedure stores `invoice_id` and `invoice_item_id`; a billed procedure cannot be billed again, and is frozen (service, price, discount) while its invoice is live. Payment is then collected through the normal screens.
6. **Timeline and audit.** Plans created, treatments completed and findings appear on the patient timeline. Plans, procedures, findings and files are audited (`dental_plan`, `dental_plan_item`, `dental_finding`, `dental_attachment`).

## Tables (migration `2026_12_02_100000_create_dental_tables.php`, additive)

| Table | Purpose |
| --- | --- |
| `dental_findings` | append-only tooth findings (tooth, condition, surfaces, notes, recorded_on, visit, doctor; `voided_at/by/reason`) |
| `dental_plans` | plan header (patient, doctor, title, diagnosis, notes, derived `status`, start/target date) |
| `dental_plan_items` | procedures (service, description, `teeth` JSON, priority, status, estimated_price, discount_amount, planned_date, completed_on, visit, doctor, `invoice_id`, `invoice_item_id`) |
| `dental_notes` | treatment / diagnosis / procedure notes |
| `dental_attachments` | X-rays, photos, consents (private-disk `path`, original name, mime, size; soft deletes) |

All carry `organization_id` and `branch_id` (set from the **patient**, so "All branches" mode cannot mis-file a record), `created_by/updated_by`, and use `BelongsToBranch` + `TracksUser`. Money is `decimal(12,2)`, compared in paise. No existing table was changed.

## Code map

- Enums: `DentalCondition`, `DentalStatus`, `DentalPriority`, `DentalNoteType`, `DentalAttachmentKind`.
- `App\Support\DentalNotation` (FDI numbers, names, outline shapes; pure).
- Models: `DentalFinding`, `DentalPlan`, `DentalPlanItem`, `DentalNote`, `DentalAttachment`.
- Services: `DentalChartService`, `DentalPlanService`, `DentalBillingService`, `DentalNoteService`, `DentalAttachmentService`, `DentalTimelineSource`.
- Policy: `DentalPlanPolicy` (`open`, `manage`, `bill`, `files`, `view`), auto-discovered; each is "permission AND the patient is visible to you" (`PatientPolicy::view`, so doctors only reach patients they have treated).
- Controllers: `DentalChartController`, `DentalPlanController`, `DentalAttachmentController`. Requests in `app/Http/Requests/Dental/`.
- Views: `resources/views/dental/` (`show`, `_chart`, `_tooth`, `_item_fields`, `_bill_panel`, `_picker_modal`, `plans/{index,create,show}`). Assets: `public/css/modules/dental.css`, `public/js/modules/dental.js` (plain JS, no framework).
- Drop-ins: `routes/modules/dental.php`, `config/nav/dental.php` ("Clinical > Dental plans"), `database/seeders/permissions/dental.php`, `config/audit_modules/dental.php`, `config/timeline_modules/dental.php`.

## Routes

`GET /dental/plans` (`dental.plans.index`, DataTable, status/doctor filters) and under `patients/{patient}/dental`: `dental.show`, `findings` (store), `findings/{finding}/void`, `notes`, `plans/create`, `plans` (store), `plans/{plan}` (show, update), `plans/{plan}/cancel-remaining`, `plans/{plan}/items`, `items/{item}` (update), `items/{item}/status`, `bill`, `attachments` (store), `attachments/{attachment}` (show, `?download=1`, delete = archive). Every nested record is checked to belong to the patient in the URL (404 otherwise).

## Permissions

| | admin | doctor | receptionist |
| --- | :-: | :-: | :-: |
| `dental.view` (chart, plans, notes, prices) | yes | yes (own patients) | yes (view only) |
| `dental.manage` (findings, plans, status, notes, archive files) | yes | yes (own patients) | no |
| `dental.files` (open / upload X-rays, photos, consents) | yes | yes (own patients) | no |
| Raise a bill from a plan | `invoices.create` + `dental.view` | no (no `invoices.create`) | yes |

## Security

- Files are stored on the **private `local` disk** under `dental/{organization}/{patient}/{uuid}.{ext}` (random name, extension from the sniffed content type, never the client's). Types: JPG, PNG, WebP, PDF, up to 10 MB, checked by Form Request (`mimes`, `max`) and again in the service. They are served **only** by `dental.attachments.show` after the policy check, with `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`, a sandboxing CSP, and `Content-Disposition` (inline only for the allowed types). No URL under `public/` or `storage/` exists; the page never prints the storage path. "Archive" soft-deletes the row and keeps the file.
- Tenant and branch isolation come from the global scopes on every model (route binding included), plus validation rules `org_exists` / `branch_exists` for ids in forms, plus the patient-in-URL check.
- All validation is in Form Requests; business rules in services; money in paise; billing runs in a transaction with `lockForUpdate` on the procedures, so two desks cannot bill the same procedure twice.

## Manual steps

`php artisan migrate` and `php artisan db:seed --class=RolesAndPermissionsSeeder` (adds the three permissions; existing custom roles need `dental.*` granted by hand). Nothing else; no config, no packages, no scheduler entry.

## Decisions and known limits

- **"Add to an existing invoice"**: saved invoices are immutable in this app (cancel and re-issue), so billing raises a **new invoice** for the ticked procedures (several plans of one patient may be combined) instead of editing a saved one. Cancelling that invoice frees its procedures to be billed again (the link is ignored while the invoice is cancelled).
- The invoice line carries the **service name** (that is how `InvoiceService` names lines); teeth are visible on the plan, not on the printed bill.
- Pending procedures cannot be billed (they are proposals); billing before completion (an advance) is allowed once approved.
- A plan's status is derived, not typed in; there is no separate plan "cancel" other than cancelling its procedures.
- Doctors cannot bill (they lack `invoices.create`); their completed work shows as "to bill" for the front desk.
- The receptionist can see notes and prices but not files (clinical images and consents).
- The odontogram is per tooth, not per surface (surfaces are recorded as text on a finding). No periodontal charting, no perio probing, no PDF export of the chart.
- Each procedure uses one service; quantity is always 1 (price is for the whole procedure, however many teeth).
- Row locks are no-ops on SQLite, so the concurrency guard in billing is verified by code review, not by the test suite; run it against MySQL before go-live.
