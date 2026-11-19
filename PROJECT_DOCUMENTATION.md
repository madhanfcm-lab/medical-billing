# Clinic Billing: Full Project Documentation

> **Purpose of this file.** A complete, self-contained description of this codebase, written so that another developer or AI
> assistant can understand it quickly and suggest or make improvements. It covers what the product does, the architecture,
> the data model, every important business rule, the security model, how to run and test it, and a list of known gaps and
> improvement ideas. Nothing here contains real credentials.
>
> Generated from the actual code (routes, migrations, services, middleware, tests) in this repository.

---

## 1. What this product is

A **medical / dental clinic billing and front-desk system**, sold as a **multi-tenant SaaS**: one installation serves many
independent clinics ("organizations"), each of which can have several branches.

It is built for **one person at the front desk doing everything**: register the patient, record the visit, bill, take payment,
print the receipt. It is deliberately **not a full Hospital Management System** (no pharmacy stock, no lab orders).

**What it covers**

| Area | Features |
| --- | --- |
| Front desk | Patients, visits, appointments (with confirmation flow), enquiries, follow-ups |
| Money | Invoices (bills), payments and receipts, "receive payment across several bills", EMI / instalment plans |
| Team | Employee list, daily attendance (check-in / check-out), manual salary entries |
| Insight | Dashboard, 8 reports (screen / Excel / PDF), append-only audit log |
| Coming soon and marketing site | The bare address shows a Coming soon page; the product's own marketing site (features, pricing, demo requests) is served on its own host. A clinic's public website is a separate static project (`harya-website`), not part of this app |
| Patient portal | Patients sign in separately to see their visits, bills and payments |
| Platform ("super admin") | The owner of the software manages customers: create clinics, branch limits, subscriptions, payments (manual + Razorpay), invoices, support mode ("sign in as this clinic") |

**Locale assumptions:** currency ₹ (Indian digit grouping `₹1,23,456.50`), dates `DD-MM-YYYY`, timezone `Asia/Kolkata`.
A fresh install contains **no demo data**. The demo clinic and its sample data are loaded only by the explicit `DemoDataSeeder`.

---

## 1a. Architecture: two independent Laravel projects

- **`clinic-billing`** (this repository): the Coming soon page at `/`, the marketing site on the marketing host, the patient portal, the clinic admin panel, the super-admin (platform) panel, the REST API v1 and the Razorpay subscription webhook. One MySQL database, `clinic_billing`; clinics are isolated from each other by `organization_id`.
- **`harya-website`** (`/Users/ology/Projects/ai/harya-website`): the static public website of Harya Dental Care. No database, no CMS, no login or admin. Its only link to this app is the "Patient Login" link to the patient-portal login URL (its `PATIENT_PORTAL_URL` setting).

They share no code, data or deployment. Everything about the old integrated website and CMS (module, tables, columns, visitor log, Google reviews) was removed here by migrations `2027_03_10_100000_remove_website_module` and `2027_03_11_100000_drop_website_columns`; those two migrations are history and stay.

---

## 1b. Multi-specialty transformation (Waves A-C)

The product was changed from a dental-first billing system into a multi-specialty clinic system. The plan, decisions, migrations and rollback limits are in `docs/transformation/PLAN.md`. Summary:

- **Language and themes (A-1).** English only. Tamil, Hindi, the language switcher, the per-user `locale` preference and the translation tooling were removed. The `users.locale` and `patient_accounts.locale` columns are dropped by migration `2027_01_01_100001`; their old values cannot be restored by rolling back. The app has a Light and a Dark theme with one brand accent colour (copied into the `brand_accent` setting) and the clinic logo. The staff themes (navy, emerald, ambient) were removed.
- **Specialties and the placeholder clinic (A-2).** Each clinic has enabled specialties (`organization_specialties`, with a primary specialty and a `specialty_state`). Dental stays optional. Existing clinics get a usage-based suggestion and keep their legacy modules until a super admin confirms them in `/platform/specialty-review` (state `pending_review`). A fresh install's single "My Clinic" is a **placeholder** (`organizations.setup_state`): it shows "Setup pending", is excluded from customer counts, revenue and reminders, and becomes configured for good as soon as it holds any real record. "Set up this clinic" on the Customers screen configures it.
- **Inventory accounting (A-3).** Stock is valued at a moving weighted average per item and branch. Added: purchase returns (`inventory_purchase_returns`, `inventory_purchase_return_items`), usage reversals (`usage_reversal` movements), a reconciliation report, and the billed-basis "Inventory cost" block on the P&L. The cash column is unchanged. The default expense category "Dental materials" is renamed "Clinical supplies (not tracked in stock)" only when it is untouched. Details: `docs/phase-a3-inventory-accounting.md`.
- **Consultations and therapy (B-1).** Template-driven consultations on the visit workflow. Structured templates: General Medicine, Physiotherapy (plus therapy plans and session tracker), Eye care, Dermatology. Basic templates: ENT, Orthopaedics, Paediatrics, Gynaecology, Custom. Tables `visit_consultations`, `therapy_plans`, `therapy_sessions`. Details: `docs/phase-b1-consultations.md`.
- **Presets and onboarding (B-2).** Specialty presets for all ten specialties in `config/specialty_presets/` (configuration only, no business records), applied by `SpecialtyPresetApplier`.  A dashboard setup guide lists the remaining setup items for clinic admins. Seeders create no demo data by default, and a clinic admin is created only when `ADMIN_EMAIL` is set.
- **Wave C (C-1, UI polish; merged in `7aaf121`).** A grouped, collapsible sidebar, role-based dashboard blocks, empty-state actions and phone-width fixes. It added no migrations and no indexes (`git log` shows no change under `database/` in that wave).
- **Final steps (wave D).** The MySQL validation was run on a local MySQL 26.7 server and recorded in `docs/mysql-validation.md` and `docs/transformation/MYSQL_GATE.md`; defects it found were fixed. It has not been run on the production MySQL 8 version (`docs/DEPLOYMENT.md`, section 16). The repository does not record whether the local database reset (PLAN section 11) was carried out.
- **Deployment.** The production checklist, environment variables (with secrets flagged), first install, backups, rollback limits and the specialty review are in `docs/DEPLOYMENT.md`.
- **Scope.** Still not a hospital management system. The specialty templates are structured or basic, not full modules, except Dental.

---

## 2. Tech stack

| Layer | Choice |
| --- | --- |
| Language / runtime | PHP 8.2+ (developed on 8.4), Laravel **12.x** (12.70 installed) |
| Database | MySQL 8 in production/dev; **SQLite in-memory for tests** |
| Front end | Server-rendered **Blade** + Bootstrap 5 + Bootstrap Icons; **no Node/npm build step** (libraries come from CDNs; app CSS/JS live in `public/`) |
| UI libraries (CDN) | jQuery, DataTables (server-side), Select2, SweetAlert2, Toastr, Chart.js |
| Auth | Laravel Breeze scaffolding (staff login and its rate-limited `LoginRequest` only; no self-registration for staff), separate `patient` guard for the portal |
| Roles / permissions | `spatie/laravel-permission` ^8.3 |
| Lists | `yajra/laravel-datatables-oracle` ^12.7 (server-side search/sort/paginate) |
| PDF | `barryvdh/laravel-dompdf` ^3.1 |
| Excel | `maatwebsite/excel` ^4.0 |
| Payments (SaaS fees) | Razorpay (orders + checkout signature + webhook) |
| Code style / tests | Laravel Pint, PHPUnit 11 |
| Queue / cache / session | All `database` driver by default |

Key sizes: 67 models, 64 service/support classes in `app/Services`, 87 controllers, 104 Form Requests, 217 Blade views, **375 routes**, **67 migrations**, 72 test classes.

---

## 3. Architecture overview

### 3.1 Layering (very consistent, easy to extend)

```
HTTP request
  → Middleware (tenant host → auth → active → email verified? → branch → subscription → permission/role)
  → Controller            thin: authorize, validate via Form Request, call a service, return a view/redirect
  → Form Request          ALL validation + friendly messages  (app/Http/Requests/*)
  → Service               ALL business rules + transactions   (app/Services/*)
  → Eloquent model        relations, casts, scopes, global tenant/branch scopes, audit trait
  → Policy                record-level authorization (e.g. "a doctor sees only their own patients")
```

Rules the code follows everywhere:
- Controllers never contain business logic; services do, and services wrap money movements in DB transactions.
- Validation lives only in Form Requests.
- Statuses are **PHP backed enums** (`app/Enums`), never magic strings.
- Pure calculation classes (no DB) exist for the two most delicate pieces of maths: `InvoiceCalculator` and `EmiScheduleGenerator`.

### 3.2 Multi-tenancy (organizations) and branches: the most important design idea

Two global Eloquent scopes make data isolation automatic:

1. **`BelongsToOrganization`** trait: while a signed-in request runs, every query gets `WHERE <table>.organization_id = <current org>`,
   and new rows are stamped with the organization. This is what stops clinic A seeing clinic B's data.
2. **`BelongsToBranch`** trait: same idea for `branch_id` (plus the organization scope). Lists, reports, dashboard and
   **route-model binding** all respect the branch automatically, so `/invoices/123` cannot resolve to another branch's invoice.

Supporting pieces:
- `App\Support\CurrentBranch` (a request-scoped singleton) holds the branch the user is working in (or "All branches").
  In console/seeder/queue contexts **nothing is filtered** (scripts see the whole database).
- `ResolveBranch` middleware sets it per request from the session (top-bar branch switcher), validated against the user's
  accessible branches. It also redirects the **super admin** to the platform panel and returns 403 if a user has no clinic or no branch.
- `ResolveTenantHost` middleware: with `BASE_DOMAIN` set, `clinicname.yourapp.com` resolves to that organization; only its own
  people may sign in there. The bare domain is the neutral front door.
- Middleware priority is deliberately rearranged in `bootstrap/app.php` so tenant host → branch → route-model binding always run in that order.
- `tests/Feature/TenancyTest.php` actively tries to break isolation.

**Per branch vs shared across branches**

| Per branch | Shared by the whole organization |
| --- | --- |
| patients, visits, invoices, payments/receipts, EMI plans, follow-ups, appointments, attendance, salary entries, audit trail, employees | services, doctors, departments, settings, number series (patient IDs, invoice and receipt numbers never repeat across branches) |

### 3.3 Request lifecycle for a typical staff page

`ResolveTenantHost` (global) → `auth` → `active` (logs out deactivated users and suspended clinics) →
`verified.if.required` → `branch` (ResolveBranch) → `subscription` (EnforceSubscription: banner, then read-only mode) →
`permission:<name>` (spatie) → controller → policy check → service → view.

---

## 4. Roles, permissions and the platform owner

### 4.1 Staff roles (spatie, guard `web`)

Three roles (`App\Enums\Role`): **admin**, **receptionist**, **doctor**. Permissions are defined in
`RolesAndPermissionsSeeder::PERMISSIONS`:

```
dashboard.view · masters.manage · patients.view/manage · visits.view/manage · invoices.view/create/cancel · payments.collect
emi.view/manage/reschedule/cancel · followups.view/manage · appointments.view/manage · enquiries.view/manage
attendance.view/manage/edit_past · employees.manage · salary.manage · reports.view · audit.view
settings.manage · users.manage · branches.manage · schedules.manage
```

| Capability | Admin | Receptionist | Doctor |
| --- | :-: | :-: | :-: |
| Dashboard | ✔ | ✔ | ✔ |
| Patients | view/register/edit | view/register/edit | **own patients only**, view |
| Visits | all | all | own visits |
| Invoices | view/create/**cancel (reason required)** | view/create | view (own patients) |
| Collect payments | ✔ | ✔ | ✘ |
| EMI | all incl. reschedule / cancel / default | view / create / collect | view |
| Follow-ups, appointments, enquiries | all | all | own patients/appointments, read-mostly |
| Attendance | any date | today + 3 days back | ✘ |
| Employees, salary, masters, reports, audit log, settings, users, branches | ✔ | ✘ | ✘ |
| Branches usable | every branch of the clinic | only assigned | only assigned |

UI hides forbidden buttons **and** every route enforces the same rule server-side.

### 4.2 Platform owner ("super admin")

- A `users` row with `is_super_admin = 1` and `organization_id = NULL`. Not a spatie role: access is the Gate `platform`
  (`Gate::define('platform', fn ($u) => (bool) $u->is_super_admin)` in `AppServiceProvider`).
- Routes under `/platform/*` are guarded by `['auth', 'active', 'can:platform']`.
- After login the super admin is redirected to **Customers** (`/platform/organizations`). They cannot open any clinic's data
  directly; they must use **support mode** ("Sign in as this clinic"), which is logged and bannered.
- Created by `php artisan clinic:make-owner <email>` or by the seeder when `SUPER_ADMIN_EMAIL` is set.
  The seeder creates one only when `SUPER_ADMIN_EMAIL` is set and no user has that e-mail yet. A blank `SUPER_ADMIN_PASSWORD` with `APP_ENV=production` gives a random password, printed once. In any other `APP_ENV` a blank password gives the published demo password `Admin@12345`, silently. So set `APP_ENV=production` before seeding, or set the password (`database/seeders/AdminUserSeeder.php`).

### 4.3 Patient portal (separate guard)

`patient` guard, `patient_accounts` table (one login per patient, `must_change_password`, `is_active`). Routes under `/patient/*`.
Staff create / reset / disable a patient's portal login from the patient page and can **"view as"** the patient.
Patients can only see their own visits, bills and payments.

---

## 5. Data model

All money columns are `decimal(12,2)`. Almost all tenant tables carry `organization_id`; branch tables also carry `branch_id`.
`created_by` / `updated_by` are filled by the `TracksUser` trait. Soft deletes on users, patients, doctors, employees, departments, services, salary payments.

### 5.1 Tables (grouped)

**Tenancy / platform**
- `organizations`: name, `max_branches`, `is_active`, `trial_ends_at`, `paid_until`, `price_per_branch`, `grace_days`, `subdomain`, notes
- `branches`: name, code, address, phone, email, `is_active` (the website-only columns were dropped by migration `2027_03_11_100000`)
- `branch_user` (pivot: which branches a login works in)
- `organization_payments`: what a customer paid the platform owner (amount, mode, months, `previous_paid_until` → `new_paid_until`, invoice_number `SUB-YYYY-NNNNN`, `source` manual/online, gateway id, gst_percent)
- `subscription_orders`: Razorpay orders (gateway_order_id, months, amount, status)
- `platform_activity`: log of everything the owner did to a customer (old/new JSON)
- `platform_sequences`: gap-free numbering for subscription invoices

**People / access**
- `users` (name, email, phone, password, `is_active`, `is_super_admin`, `organization_id`, `last_login_at`), spatie tables (`roles`, `permissions`, `model_has_*`, `role_has_permissions`)
- `patient_accounts` (portal logins)
- `employees` (linked optionally to a user; employee_code, designation, joining_date)

**Clinical / front desk**
- `patients` (`uhid` e.g. `PAT-2026-00001`, demographics, blood group, allergies, emergency contact)
- `visits` (patient, doctor, date, chief_complaint, diagnosis, treatment_given, notes)
- `appointments` (booking_number, patient, doctor, date/time, duration, `appointment_type`, status, confirmation fields, cancel reason, linked `visit_id`)
- `doctor_schedules` (doctor, branch, ISO weekday, start/end time, optional break, slot minutes; unique per doctor+branch+weekday), `doctor_time_offs` (doctor, nullable branch, starts_at/ends_at, kind leave|blocked, reason)
- `follow_ups` (patient, doctor, date/time, reason, status, `rescheduled_from_id`, `completed_visit_id`, optional `emi_plan_id`, contact tracking)
- `enquiries` (phone/WhatsApp/walk-in leads: name, phone, treatment, preferred date/slot, source, status, `patient_id`, `appointment_id`, ip)

**Billing**
- `services` (catalogue: name, category, default_price, gst_percent), `departments`, `doctors` (consultation_fee, qualifications)
- `invoices` (`invoice_number` INV-…, totals, discount type/value/amount/reason, `paid_amount`, `balance_amount`, status, cancel fields) + `invoice_items` (qty, `unit_price`, **`list_price`** = standard price remembered, discount, GST%, tax, line_total)
- `payments` (`receipt_number` RCP-…, `type` invoice|emi, amount, mode, reference_no, `batch_ref` UUID that groups one combined receipt, `balance_after`)
- `emi_plans` (plan_number EMI-…, total / down_payment / financed_amount, months, monthly_amount, due_day, dates, paid/balance, status, optional `invoice_id`), `emi_installments` (no, due_date, amount, paid_amount, status), `emi_payment_allocations` (payment ↔ installment amounts), `emi_reschedules` (old schedule JSON snapshot)
- `number_sequences` (type, year, last_number, organization_id): the per-type, per-year, per-tenant counters

**HR**
- `attendances` (unique per employee/day; status present/absent/half_day/leave, check_in/out), `salary_payments` (for_month, amount, mode)

**Audit**
- `activity_logs` (user, event, polymorphic subject, `subject_label`, description, `old_values`/`new_values` JSON, ip, branch, organization, `impersonated_by`). **Append-only.**

**Settings**
- `settings` (key/value per organization: clinic name, logo path, prefixes, GSTIN, brand accent…)

**Laravel infrastructure:** `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `sessions`, `password_reset_tokens`, `migrations`.

### 5.2 Enumerations

| Enum | Cases |
| --- | --- |
| InvoiceStatus | unpaid, partially_paid, paid, cancelled |
| PaymentMode | cash, upi, card, bank_transfer, cheque (non-cash requires a reference number) |
| PaymentType | invoice, emi |
| EmiPlanStatus | active, completed, defaulted, cancelled |
| InstallmentStatus | pending, partially_paid, paid, overdue |
| FollowUpStatus | scheduled, completed, missed, cancelled, rescheduled |
| AppointmentStatus | scheduled (= "awaiting confirmation"), confirmed, checked_in ("Arrived"), completed, cancelled, no_show |
| AppointmentType | consultation, follow_up, treatment, checkup, emergency (optional on an appointment) |
| AppointmentAction | booked, updated, rescheduled, confirmed, cancelled, checked_in, completed, no_show (what the `AppointmentActivity` event reports) |
| EnquiryStatus | new, contacted, booked, closed |
| ConfirmationMode | phone, whatsapp, sms, in_person |
| AttendanceStatus | present, absent, half_day, leave |
| ServiceCategory | consultation, procedure, lab, pharmacy, other |
| Gender, BloodGroup, Role | as named |

### 5.3 Document numbers

`PAT-2026-00001`, `INV-2026-00001`, `RCP-2026-00001`, `EMI-2026-00001` (prefixes configurable in Settings; booking numbers for appointments;
`SUB-2026-00001` for platform subscription invoices). Produced by `NumberGenerator::next(type, prefix, year)`: a row per (type, year, organization) is
locked with `SELECT … FOR UPDATE` inside a transaction → **gap-free, never reused, safe under concurrency**. Changing a prefix affects only new numbers.

---

## 6. Core business rules (the parts that matter most)

### 6.1 Money handling
- Stored as `decimal(12,2)`; **all arithmetic is done in integer paise** to avoid float drift; results returned as `"0.00"` strings.
- Every money-moving operation runs inside a DB transaction and locks the affected rows (`lockForUpdate`), so two desks cannot double-collect or overpay.
- Invoices and payments are **never deleted**. An invoice is *cancelled* (admin only, reason required, cannot cancel while it has an open EMI plan); money already collected stays on record. Refunds are handled outside the app.
- A saved invoice **cannot be edited**; cancel and re-issue. This is what keeps the books trustworthy.

### 6.2 Invoice maths (`InvoiceCalculator`, mirrored exactly in `public/js/invoice-form.js`)
```
line gross    = qty × unit price
line taxable  = gross − item discount
line tax      = round(taxable × GST% / 100)
subtotal      = Σ taxable
bill discount = fixed ₹ or % of subtotal (reason required, cannot exceed subtotal)
tax           = Σ line tax × (subtotal − discount) / subtotal     (GST scales with the discount)
grand total   = subtotal − discount + tax
```
- Choosing a doctor auto-adds their consultation fee as the first line (editable / removable).
- Each line remembers its **standard (list) price**; if the staff lowers it, the UI flags `↓ ₹300 less` and the invoice shows "below standard prices". This is separate from the discount (which needs a reason).
- A missing service can be added from inside the bill (`services.quick-store`) by anyone who can bill.
- "Also record today's visit" (default on) creates the visit in the same step.

### 6.3 Payments
- `PaymentService::collectForInvoice` (partial or full; rejects overpayment; non-cash needs a reference). Invoice status: Unpaid → Partially paid → Paid, updated automatically.
- **Receive payment** (patient page, `PatientPaymentService::collect`): one amount applied to the patient's unpaid bills **oldest first**; one receipt row per bill (so each bill's history stays exact), all sharing a `batch_ref` so a **single combined receipt** can be printed. The UI shows the split before confirming.
- Bills that belong to an open EMI plan are paid **through the plan**, never directly.

### 6.4 EMI plans (`EmiScheduleGenerator`, `EmiService`, `EmiPaymentService`)
- Provide **either** months **or** monthly amount; the other is derived. ₹30,000 at ₹3,000 → 10 instalments. In months mode the last instalment absorbs rounding (₹10,000/3 → 3,333 + 3,333 + 3,334). Max 60 months.
- First due date = next occurrence of the due day on/after the start date; day 31 falls on the last day of shorter months.
- Optional down payment (collected and receipted at creation). A plan can **split an existing unpaid invoice**; payments on the plan then also settle the invoice, which is closed to direct payment while the plan is open.
- Payments are flexible: any amount up to the balance, applied to the oldest unpaid instalment first, with overflow carried forward (`emi_payment_allocations`). Paying the whole balance = early settlement.
- Admin-only: **reschedule** (old schedule snapshotted in `emi_reschedules`, paid instalments kept, part-paid one closed at what was paid), **cancel**, **mark defaulted**, **reactivate**.
- Nightly `emi:mark-overdue` flags past-due instalments; lists and dashboard also compute overdue live so a missed night is harmless.

### 6.5 Appointments (`AppointmentService`)
- Book → *Awaiting confirmation* → staff ring/WhatsApp the patient → **Confirm** (records how) → **Arrived** (creates today's visit and opens the patient page) / Cancel (reason) / No-show.
- Changing day/time/doctor of a confirmed appointment returns it to *Awaiting confirmation*.
- **Doctor double-booking guard** (`guardClash`), also across branches; the desk can override with "Book anyway". A printable slip exists.
- **Statuses** now include `completed` (reached only from `checked_in`; the desk or the doctor it is with may complete). An optional `appointment_type` (consultation, follow_up, treatment, checkup, emergency) is stored on the appointment.
- **Working hours (Phase 1):** `DoctorAvailabilityService` checks every book / update / reschedule against `doctor_schedules` (one row per doctor, branch and ISO weekday: start, end, optional break, slot minutes) and `doctor_time_offs` (leave / blocked ranges, branch nullable = all). A doctor with **no** schedule rows is unrestricted (backwards compatible); leave always applies. Working hours cannot be overridden by "Book anyway", only double-booking can.
- **Concurrency:** `AppointmentService` locks the doctor's row (`SELECT ... FOR UPDATE`) at the start of every booking, move and reschedule, so two desks serialise per doctor. (SQLite ignores row locks, so this is verified by code review and needs a MySQL run, not by the PHPUnit suite.)
- **Reschedule** (`AppointmentService::reschedule`, used by drag-and-drop) keeps duration, reason and type, re-checks hours and clashes, and returns a confirmed appointment to *Awaiting confirmation*.
- **Inline new patient:** `book()` can register a walk-in in the same transaction (`new_patient[name|phone|gender]`, needs `patients.manage`, same twin check as the patient form).
- **Events:** `AppointmentActivity` (`ShouldDispatchAfterCommit`) carries an `AppointmentAction` (booked, updated, rescheduled, confirmed, cancelled, checked_in, completed, no_show). No listeners yet: the hook for future reminders.
- A booking may not run past midnight (a single check shared by the form, the calendar and the service).

### 6.5b Appointment calendar (Phase 1)
`GET /appointments/calendar` (permission `appointments.view`) renders `appointments/calendar.blade.php` with **FullCalendar 6.1.15 from a pinned CDN** (no npm step). The page talks to four small JSON endpoints in `AppointmentCalendarController`:
`GET /appointments/calendar/events` (appointments in a window, filters: doctor, branch, status, type; doctors only ever get their own), `GET .../availability` (shading of one doctor's off hours, break and leave),
`GET .../slots` (a doctor's free start times on a day; `null` means no schedule), and `POST /appointments/{appointment}/reschedule` (drag-and-drop). `POST /appointments/{appointment}/complete` closes an arrived appointment.
All times are exchanged as naive clinic-local `Y-m-d\TH:i:s` strings and the calendar runs in `timeZone: 'UTC'` mode purely so nothing is shifted by the browser's zone. The booking pop-up (`partials/book-appointment-modal.blade.php` + `public/js/app.js`) is shared with the rest of the app;
on the calendar page it calls `window.onAppointmentBooked` to redraw instead of reloading. The weekly hours and leave are edited at `doctors/{doctor}/schedule` (permission `schedules.manage`, admin).

### 6.6 Follow-ups (`FollowUpService`)
Scheduled → Completed / Missed / Cancelled / Rescheduled. "Complete & record visit" opens a pre-filled visit and links it. Reschedule keeps the old record and links the new one. Nightly `followups:mark-missed`.
Contact attempts (phone/WhatsApp/SMS/in person) are recorded; a booked appointment can be linked.

### 6.7 Enquiries (`EnquiryService`)
Phone, WhatsApp or walk-in enquiries are saved first. Staff mark *Contacted* (with note), *Close* (with reason) or **Book**: the person becomes a patient (matched on mobile **and** name so families sharing a phone stay separate) and the appointment form opens pre-filled; saving marks the enquiry *Booked*.
Nobody becomes a patient and no doctor slot is taken until staff have spoken to them. Spam protection: honeypot field, double-click dedupe, rate limits (5 per minute, 40 per day per IP).

### 6.8 Attendance & salary
- One row per employee per day (DB unique key). Receptionists can edit today + 3 days back; older edits need `attendance.edit_past` (admin). Monthly matrix view.
- Salary entries are **manual records** (no payroll calculation).
- Users and Employees are two records for the same person: creating a user adds an employee by default; "Add them to Employees" back-fills.

### 6.9 Audit log
Every create/update/delete of audited models (invoices, payments, EMI plans, attendance, salary, appointments, enquiries) is written to `activity_logs` with who, when, IP and old → new values, **in the same transaction** as the change (no change without a log line, none without a change). Special events (cancel, default, reschedule…) have their own names. Support-mode actions are tagged with `impersonated_by`. There is no edit/delete UI for the log.
To audit a new model: `use Auditable;`, override `auditLabel()`/`auditEvent()` if wanted, add to `ActivityLog::TYPES` and the morph map in `AppServiceProvider`.

### 6.10 Reports (admin only)
Daily Collection, Invoices, Outstanding Dues, EMI Plans, Follow-ups, Doctor-wise Revenue, Attendance, Salary Payments. Date-range + branch filters; each exports to **Excel** (one sheet per table, real numbers/dates) and **PDF**. Screen shows first 500 rows per table; totals and exports cover everything.
To add a report: extend `App\Reports\AbstractReport`, return sections from `run()`, register in `ReportRegistry`: page, Excel and PDF come free.

---

## 7. SaaS / platform features (the "super admin" side)

| Feature | How it works |
| --- | --- |
| Create customer | `OrganizationService::create` makes organization + first branch + admin login + settings; shows a ready-to-send message (copy / WhatsApp) with credentials |
| Self sign-up | `ALLOW_SIGNUP=true` enables `/start`; creates org + *Main Branch* + admin + free trial (`TRIAL_DAYS`); optional email verification (`REQUIRE_EMAIL_VERIFICATION`) |
| Branch pricing | `max_branches` per organization (default `DEFAULT_BRANCH_LIMIT`); cannot add/re-activate beyond it |
| Subscription state | Trial → Paid → (grace days, default 7) Overdue banner → **Read-only** (view/search/print, nothing new saved, HTTP 402 for JSON) → payment restores instantly. Suspended = fully off. A customer with no trial and no payments (legacy install) is never restricted |
| Recording payments | Manual (cash/UPI/card/bank/cheque) or **online via Razorpay** (1/3/6/12 months). Cover moves forward from the current cover end (paying early loses nothing); latest payment can be undone |
| Razorpay | `RazorpayGateway` creates orders; confirmed twice (browser callback + signed webhook `/webhooks/razorpay`, CSRF-exempt) and counted once |
| Invoices | Numbered `SUB-YYYY-NNNNN`, optional GST split (`PLATFORM_GST_PERCENT`), PDF, e-mailed (`SubscriptionPaymentReceived` mailable) |
| Support mode | "Sign in as this clinic" (impersonation) with banner; start/stop logged; audited rows marked *support*; does not count as the clinic's login |
| Per-clinic address | `BASE_DOMAIN` + wildcard DNS/cert → `clinicname.yourapp.com` |
| Customers page | Status (Paid/Trial/Overdue/Read-only/Suspended), branches used vs paid, monthly amount, usage (patients, bills this month, logins), last sign-in, revenue summary, filters |
| Activity | `platform_activity`: every action on a customer with before/after |

---

## 8. Coming soon page and marketing site

The bare address (`/`) shows a **Coming soon** page. The product's own marketing site (`routes/marketing.php`: features, pricing, book a demo, privacy, terms) is served on the marketing host (`config/hosts.php`). A clinic's own address (`/clinicname` or `clinicname.<base domain>`) has no public pages: its root goes to that clinic's staff sign-in, and its patients use the patient portal at `/clinicname/patient/login`. Every other bare public path is a 404.

The clinic's public website is a **separate static project**. It is not served, built or configured by this app, and branches and doctors carry no website fields. `NoIndexPrivateAreas` keeps the staff system, sign-in pages and platform panel out of search engines.

- **Look:** a Light and a Dark theme, one brand accent colour (the `brand_accent` setting) and the clinic logo. `config/theme.php` and `ThemeService` no longer exist (`tests/Feature/TwoThemesTest.php` asserts it).
- **Enquiries** are entered by staff (phone, WhatsApp, walk-in). Enquiries from before the website was removed keep their `website` source and show it as *Website*.

---

## 9. Project layout

```
app/
  Console/Commands/   MakePlatformOwner, MarkOverdueInstallments (emi:mark-overdue), MarkMissedFollowUps (followups:mark-missed), GenerateRecurringExpenses, SpecialtyBackfillReport
  Enums/              16 backed enums (statuses, modes, roles, appointment type and action)
  Events/             AppointmentActivity (fired after every appointment change; nothing listens yet)
  Exports/            ReportExport + per-section sheets (maatwebsite/excel)
  Http/Controllers/   ~50 thin controllers (+ base); Platform/, Marketing/, Portal/, Auth/ sub-folders
  Http/Middleware/    ResolveTenantHost, ResolveBranch, EnsureUserIsActive, EnforceSubscription, EnsureEmailIsVerifiedIfRequired,
                      EnsurePortalAccount, NoIndexPrivateAreas
  Http/Requests/      45 Form Requests: all validation, grouped by area
  Mail/               SubscriptionPaymentReceived
  Models/             35 models (incl. DoctorSchedule, DoctorTimeOff); Concerns/{BelongsToOrganization, BelongsToBranch, Auditable, TracksUser}
  Policies/           Appointment, EmiPlan, FollowUp, Invoice, Patient, Payment, Visit
  Providers/          AppServiceProvider (gate "platform", morph map, rate limiters, login listener)
  Reports/            AbstractReport + 8 reports + ReportRegistry/Filters/Formatter/Result/Section
  Services/           28 services (incl. DoctorAvailabilityService, DoctorScheduleService) (see section 6/7/8)
  Support/            CurrentBranch, TenantHost, helpers.php (money/date formatting), AmountInWords, Whatsapp (wa.me links), Color
bootstrap/app.php     middleware aliases, priority ordering, CSRF exceptions (razorpay webhook)
config/               clinic.php (SaaS/platform settings), permission.php, plus Laravel defaults
database/migrations/  35 migrations (Oct–Nov 2026)
database/seeders/     RolesAndPermissionsSeeder, AdminUserSeeder, DemoDataSeeder
public/css/           app.css (the staff design system: tokens → base → layout → components → screens), site.css (portal, sign-in and error pages)
public/js/            app.js, invoice-form.js (mirrors InvoiceCalculator), emi-form.js, theme.js
resources/views/      157 Blade views; partials/ for shared pieces; invoices/_form is the one bill form (full page + slide-over)
routes/               web.php (all routes), auth.php (login/logout/password), console.php (scheduler)
tests/                Feature/ (30 classes + Auth/), Unit/ (3 classes), Concerns/
```

### Scheduler (needs one cron line: `* * * * * php artisan schedule:run`)

| Time | Command | Purpose |
| --- | --- | --- |
| 00:10 | `emi:mark-overdue` | flag unpaid instalments past due |
| 00:15 | `followups:mark-missed` | scheduled follow-ups before today → Missed |
| 00:20 | `expenses:generate-recurring` | create recurring expenses that fell due (as "submitted") for approval |

Locally, run `php artisan schedule:work` instead of the cron line.

### Route map (375 routes; the largest prefixes)
`patients` (13) · `appointments` (11) · `patient` (11, portal) · `platform` (11, super admin) · `emi-plans` (10) · `follow-ups` (10) · `enquiries` (9) · `employees` (8) · `invoices` (8) · `services`/`doctors`/`departments`/`users`/`salary-payments`/`visits`/`branches` (6 each) · `reports` (4) · plus attendance, payments/receipts, subscription, profile, settings, brand, marketing and Coming soon pages, sign-up (`/start`), webhooks.
Notable middleware stacks in `routes/web.php`:
- Staff area: `['auth','active','verified.if.required','branch','subscription']` + `permission:<x>` or `role:admin`
- Platform: `['auth','active','can:platform']` + prefix `/platform`
- Portal: `guest:patient` / `['auth:patient','portal']` + prefix `/patient`
- `/admin` and `/portal` are only convenience redirects to login/dashboard (they are **not** the super admin panel).

---

## 10. Configuration (`.env`)

| Key | Meaning |
| --- | --- |
| `APP_*`, `DB_*`, `SESSION_*`, `QUEUE_CONNECTION`, `CACHE_STORE`, `MAIL_*` | Standard Laravel. `APP_TIMEZONE=Asia/Kolkata` |
| `ADMIN_NAME/EMAIL/PASSWORD` | A clinic admin created by seeding **only when `ADMIN_EMAIL` is set** (blank by default). With no `ADMIN_PASSWORD`, a random password is generated and printed once, in every environment. No known default password is used |
| `SUPER_ADMIN_NAME/EMAIL/PASSWORD` | Platform owner login created by the seeder only when an e-mail is set |
| `ALLOW_SIGNUP`, `DEFAULT_BRANCH_LIMIT`, `TRIAL_DAYS` | Self sign-up and trial behaviour |
| `PRICE_PER_BRANCH`, `SUPPORT_CONTACT` | Default price and who lapsed clinics should contact |
| `PLATFORM_NAME/ADDRESS/GSTIN/GST_PERCENT`, `PAYMENT_INSTRUCTIONS` | Seller details printed on subscription invoices |
| `RAZORPAY_KEY_ID/KEY_SECRET/WEBHOOK_SECRET` | Online subscription payment (blank = buttons hidden). Webhook: `/webhooks/razorpay`, events `payment.captured`, `order.paid` |
| `BASE_DOMAIN` | Per-clinic subdomains (needs wildcard DNS + certificate) |
| `REQUIRE_EMAIL_VERIFICATION` | Self-signed-up clinics must verify e-mail first |
| `HOST_SEPARATION`, `HOST_MARKETING`, `HOST_APP`, `HOST_ADMIN` | Host separation (`config/hosts.php`): marketing site and Coming soon page; staff app, patient portal, REST API and webhook; platform panel. Off unless true (on by default when `APP_ENV=production`). Bare host names; defaults `yourproduct.localhost`, `app.` and `admin.` of it are placeholders |
| `PATH_SITES` | Each clinic's sign-in also works as `/clinicname/login` (default true) |
| `PRODUCT_*` | The product's public identity on the marketing site (name, tagline, legal name, contact details, price text, social links); all optional |
| `SECURITY_HEADERS`, `SECURITY_CSP`, `SECURITY_CSP_REPORT_ONLY`, `SECURITY_HSTS` | Security headers switches (`config/security.php`) |
| `GATE_DB_USERNAME`, `GATE_DB_PASSWORD` | Test tooling only (`scripts/mysql-gate`): a MySQL login limited to databases named `zz_clinic_gate_*`. The application never reads them |

**MySQL users.** Never run the app as root. The application user (`clinic_billing_app`) has privileges only on the `clinic_billing` database; the test tooling uses the separate `GATE_DB_*` login, which cannot touch it. Passwords exist only in the local `.env` (never committed).

Config is read through `config('clinic.*')` (not `env()` in code) so `php artisan optimize` / config caching works in production.

---

## 11. Running it

```bash
composer install
cp .env.example .env && php artisan key:generate
# create MySQL database `clinic_billing` (utf8mb4) and set DB_* in .env
php artisan migrate                # tables
php artisan db:seed --class=RolesAndPermissionsSeeder   # roles and permissions only; no demo data
php artisan storage:link
php artisan clinic:make-owner you@example.com           # platform owner login
php artisan serve --port=8002      # http://127.0.0.1:8002     (login: /login)
php artisan schedule:work          # second terminal: the three scheduled jobs
```
Then sign in as the platform owner and press **Set up this clinic** on Customers (see `docs/DEPLOYMENT.md`).
Composer scripts: `composer setup` (install, `.env`, key, `migrate --force`, `db:seed --force`, `storage:link --force`), `composer dev` (`artisan serve`), `composer test` (`config:clear` then `artisan test`), and `composer demo` (`migrate:fresh --seed --force`, which drops every table first). Neither `setup` nor `demo` loads demo data. `php artisan migrate:fresh --seed` resets the database to the system seed, with no demo data.

Demo data (only with `php artisan db:seed --class=DemoDataSeeder`, never in production): 12 patients, 3 doctors, 12 services, 18 invoices in all states, a braces EMI plan (₹30,000 at ₹3,000/month, one paid, one part-paid, overdue visible), follow-ups in every status, 5 employees with attendance and salary, plus a second separate clinic ("Sunrise Family Clinic") to demonstrate tenant isolation.
The demo logins use well-known demo passwords documented in the README. They exist only after the demo seeder runs (**change or delete before real use**).

**Going-live checklist** (full version in `docs/DEPLOYMENT.md`): `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, strong passwords, `migrate --force`, `db:seed --class=RolesAndPermissionsSeeder --force`, `clinic:make-owner`, set up the first clinic (no demo data), the specialty review (`specialty:backfill-report`, then `/platform/specialty-review`), `php artisan optimize`, the cron line, **daily database backups with a tested restore**, `SESSION_SECURE_COOKIE=true`, fill Settings before the first invoice, delete demo logins.
Front-end libraries load from CDNs: an offline clinic must vendor them into `public/vendor/` and edit `partials/assets-head.blade.php` / `assets-scripts.blade.php`.

---

## 12. Testing

`php artisan test` runs against in-memory SQLite and never touches a real database. The suite has **1,344 tests / 14,848 assertions** (1,340 pass; 4 MySQL-only tests skip on SQLite) (72 test classes: access control, appointments and calendar, audit, billing, EMI, branches, tenancy and clinic isolation, host separation, marketing site, inventory, records, consultations and therapy, payroll, GST, API, portal, subscriptions, security headers, and more).

SQLite hides MySQL-only differences (row locks, foreign keys added to existing tables, collation), so the suite is also run on MySQL, only through the gate: `bash scripts/mysql-gate/gate.sh create <suffix>`, then `migrate <db>`, `phpunit <db>`, and `drop <db>` (throwaway databases named `zz_clinic_gate_*`, limited `GATE_DB_*` login; see `docs/transformation/MYSQL_GATE.md`). MySQL-only tests (such as `OrganizationForeignKeysTest`) are skipped on SQLite with a message.

---

## 13. Security model (what already exists)

- Tenant isolation by global scopes + `TenancyTest`; cross-clinic and cross-branch access resolved at route-binding time.
- Authorization at three levels: route middleware (`permission:` / `role:` / `can:platform`), Form Request `authorize()`, record-level Policies.
- Passwords hashed (`hashed` cast); login rate limiting on both the staff login (Breeze `LoginRequest`) and the patient-portal login (5 failed tries, 10-minute lockout); inactive/suspended accounts are logged out on the next request.
- No self-registration for staff; password resets are admin-driven (no e-mail reset flow).
- Money integrity: integer paise, row locks, no delete of financial records, audit log written in the same transaction.
- Webhook authenticity via Razorpay HMAC signatures; CSRF exempt only for `webhooks/razorpay`.
- The public Book a Demo form is protected by a honeypot and a throttle.
- Security headers (`SecurityHeaders` middleware, `config/security.php`): nosniff, frame, referrer and permissions policies, a Content-Security-Policy and HSTS in production. The CSP still allows inline scripts and styles; `config/security.php` states the limits.
- The database carries real foreign keys from every tenant table's `organization_id` to `organizations` (ON DELETE RESTRICT), including the 20 added by migration `2027_03_12_100000`; the columns remain nullable.
- Private areas marked `noindex`.

---

## 14. Known limits (by design)

- Not a full HMS: no pharmacy stock, lab orders, e-prescriptions, clinical imaging.
- Cancelling an invoice that already has payments keeps those payments; refunds are manual/outside the app.
- *Receive payment* covers unpaid bills only; EMI-linked bills are paid via the plan; saved invoices cannot be edited.
- GST is per line (after item discount); no GST return / e-invoice integration.
- WhatsApp is click-to-chat (`wa.me`) only; nothing is sent automatically. No SMS gateway.
- No automatic reminder e-mails before a subscription ends; no recurring (auto-debit) subscription payments.
- Staff password reset is admin-driven only; no 2FA.
- Reports are admin-only (they include salary and revenue).

---

## 15. Improvement ideas (a good starting list for another AI / developer)

**Product**
1. ~~Appointment calendar with drag-to-reschedule~~ (done in Phase 1). Still open: a per-doctor multi-column (resource) day view, and online self-booking with live slot availability.
2. Automatic **reminders** (WhatsApp Business API / SMS / e-mail) for appointments, follow-ups, EMI dues and subscription expiry.
3. **Refund / credit-note** flow instead of "handled outside the app"; patient **advance/wallet** balance.
4. **Treatment plans** with tooth charting (dental), prescriptions and consent forms, file/X-ray attachments on visits.
5. ~~Inventory/consumables, expense tracking, profit and loss~~ (done, Phases 5-6, A-3). Open: lab/vendor payments.
6. GST-compliant e-invoicing / GSTR export; multiple tax slabs per bill.
7. ~~Payroll calculation from attendance; payslips~~ (done, Phase 8).
8. Self-service password reset (e-mail OTP) and **2FA** for admin/platform users.
9. ~~Multi-language UI (English + Tamil/Hindi)~~ Removed by decision in the transformation: the app is English only.

**Engineering**
1. **Queue** the heavy work (PDF/Excel exports, subscription e-mails); run a real queue worker (`QUEUE_CONNECTION=database` is configured but jobs are largely synchronous).
2. Cache dashboard/report aggregates; add DB indexes review for large tenants (the `organization_id`/`branch_id` global scopes are on every query: confirm composite indexes like `(organization_id, branch_id, created_at)`).
3. Vendor or build front-end assets (Vite) instead of CDN dependencies; consider Livewire/Alpine or Inertia for the interactive bill and EMI forms (currently jQuery + hand-written JS that **duplicates** the PHP calculator logic and must be kept in sync).
4. ~~API layer~~ (done: REST API v1, `docs/api-v1.md`). Open: OpenAPI docs.
5. Run the test suite against MySQL in CI; add browser tests (Playwright/Dusk) for the desk workflow; add static analysis (Larastan) and a CI pipeline.
6. Make the global scopes safer against accidental `withoutGlobalScopes()` leaks (centralise and test each use; consider a database-level safety net such as MySQL views/row-level policies or per-tenant DBs for large customers).
7. Backups and observability: scheduled DB dumps, Sentry/Bugsnag, structured logs, health checks beyond `/up`.
8. Accessibility and mobile polish of the staff UI (the README reports a 390px-width pass, but no automated a11y checks).
9. Review rate limiting for `/start` (self sign-up is limited to 6 per minute) and consider account-level lockout alerts for `/login`.
10. `DemoDataSeeder` and the README contain well-known demo passwords. The seeder is no longer run by default, but nothing stops it being run in production; consider a guard.

---

## 16. Modules added in Phases 2-10
Each module plugs in through drop-in files (`docs/MODULE_CONTRACT.md`) and has its own document with tables, permissions, routes, commands, decisions and known limits. **Read the module's document before changing it.**

| Phase | Module | Where in the app | New permissions | Document |
| --- | --- | --- | --- | --- |
| 1 | Appointment calendar, doctor working hours and leave | Appointments > Calendar; Doctors > clock button | `schedules.manage` | Appointments section above |
| 2 | Dental: FDI tooth chart, treatment plans, clinical notes and files, billing from plans | Patient page > Dental; Clinical > Dental plans | `dental.view`, `dental.manage`, `dental.files` | `docs/phase-2-dental.md` |
| 3 | Financial analytics dashboard (9 charts, filters, 3 new reports) | Insights > Financial analytics | `reports.view` (admin) | `docs/phase-3-analytics.md` |
| 4 | Patient medical records: history, conditions, medications, notes, prescriptions, documents, timeline | Patient page > Medical record | `records.view`, `records.manage`, `prescriptions.manage`, `records.documents` | `docs/phase-4-records.md` |
| 5 | Inventory and consumables: items, suppliers, purchases, usage, adjustments, branch transfers, alerts, valuation | Inventory menu | `inventory.view`, `inventory.manage`, `inventory.adjust`, `suppliers.manage` | `docs/phase-5-inventory.md` |
| 6 | Expenses, approval, recurring expenses, profit and loss | Finance menu | `expenses.view`, `expenses.manage`, `expenses.approve`, `finance.pnl` | `docs/phase-6-expenses.md` |
| 7 | GST reports, CGST/SGST/IGST split, HSN/SAC, accountant exports | Insights > GST reports | `gst.view`, `gst.export` | `docs/phase-7-gst.md` |
| 8 | Payroll: salary structures, monthly runs, review/approve/pay, payslips | Team > Payroll | `payroll.view`, `payroll.manage`, `payroll.approve`, `payroll.pay`, `payroll.self` | `docs/phase-8-payroll.md` |
| 9 | ~~Languages: English, Tamil, Hindi~~ Removed: English only (historical record) | none | none | none (historical) |
| 10 | REST API `/api/v1` (token login, patients, appointments, visits, invoices, payments, treatment plans, dashboard summary) | `routes/api.php` | `api.access` | `docs/phase-10-api.md`, `docs/api-v1.md` |
| 10 | Mobile layout improvements | all screens | none | `docs/phase-10-mobile.md` |

**Upgrading an existing installation to this version (in this order):**
1. Back up the database and `storage/app/private`.
2. `php artisan migrate --force` (19 additive migrations; none change existing data, one seeds default expense categories per clinic).
3. `php artisan db:seed --class=RolesAndPermissionsSeeder --force` (adds the permissions above; admin gets all, doctors and receptionists get the defaults each document describes. Custom roles need them granted by hand).
4. Make sure the scheduler cron runs (`* * * * * php artisan schedule:run`): a nightly job now also generates recurring expenses (`expenses:generate-recurring`, 00:20).
5. Optional `.env` keys: `API_TOKEN_TTL_DAYS`, `API_MAX_TOKENS_PER_USER`, `API_RATE_LIMIT`, `API_RATE_LIMIT_IP`, `API_LOGIN_ATTEMPTS`, `API_LOGIN_ATTEMPTS_IP`, `RECORDS_DISK`, `RECORDS_MAX_UPLOAD_KB`, `PAYROLL_LEAVE_IS_PAID`, `PAYROLL_UNMARKED_DAYS_PAID`. Clinical, expense and dental files live on the private disk: **include `storage/app/private` in backups.**
6. Open the GST page once the clinic's GSTIN is set (Settings), and fill HSN/SAC on services.
7. Languages: the app is English only (Tamil and Hindi were removed; see section 1a). The transformation release also drops the `locale` columns, and its migrations have rollback limits: see `docs/DEPLOYMENT.md` before upgrading.

**Things the owner must decide (the modules deliberately leave them open):**
- **Inventory purchases and expenses are not linked.** `expenses.source_type/source_id` exists for it, but nothing creates an expense from a purchase: pick one rule (the purchase is the expense, or stock is expensed when used) so dental materials are never counted twice.
- Salary payments are *not* expenses (the P&L shows them as a separate line): do not also enter salary as an expense.
- Accounting basis: the P&L headline is **cash basis** with accrual shown beside it; GST reports are **accrual by invoice date**. Both are stated on screen.
- PDFs (invoice, receipt, report, payslip, subscription) are always **English**, as is the whole app.

**Verification status:** all of the above is tested on **SQLite only** (the test suite). Before go-live run the migrations and the test suite once against **MySQL 8** (point `DB_CONNECTION=mysql` and a throw-away `DB_DATABASE` at it in `phpunit.xml`): several modules rely on row locks (`SELECT ... FOR UPDATE`: appointments, stock, billing from dental plans, payroll, expenses) that SQLite ignores, so their concurrency protection is verified by code review only.

---

## 17. Quick glossary

| Term | Meaning |
| --- | --- |
| Organization | A customer clinic (tenant). All its data carries `organization_id` |
| Branch | A location of an organization; most records carry `branch_id` |
| Platform / super admin | The software owner; `users.is_super_admin = 1`, no organization |
| Bill / Invoice | What was done and what it costs (`INV-…`); never deleted, only cancelled |
| Receipt | Proof of a payment (`RCP-…`); one *Receive payment* across several bills prints as one combined receipt (`batch_ref`) |
| EMI plan | Payment schedule for a large treatment (`EMI-…`), optionally tied to an invoice |
| UHID | Patient ID (`PAT-YYYY-NNNNN`) |
| Support mode | Super admin "signs in as" a clinic admin (impersonation), logged and bannered |
| Read-only mode | Clinic whose subscription lapsed beyond grace days: can view/print, cannot save |

---

**Verified test status:** after the multi-specialty transformation, `php artisan test` gives **1,318 tests passed, 13,362 assertions, 0 failures (SQLite); 1,315 of the then 1,315 tests also pass on MySQL (details in docs/transformation/MYSQL_GATE.md). Before the transformation (Phases 1-10): 1,028 tests, 13,521 assertions, 0 failures** (SQLite in-memory). Baseline before Phase 1: 623 tests. **Not yet run against MySQL.**
