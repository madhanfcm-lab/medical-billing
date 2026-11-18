# Multi-specialty transformation: audit, analysis and plan (Stage 1)

Status: **revision 4 (final plan correction). Plan only: no application code changed, no migration run, database not reset, no agent started. Ready for ONE overall execution authorization (section 14).** Verified baseline on commit `bdc8377`: 1,028 tests pass on SQLite, and 1,028 pass on MySQL (`docs/mysql-validation.md`).
The request was reviewed line by line instead of executed blindly: each part below is marked **DO**, **DO (changed)** or **SKIP / DEFER** with the reason.

## 1. What the audit found

| Area | Fact (measured on the repository) |
| --- | --- |
| Git / agents | clean tree, branch `feature/phase-1-appointment-calendar`, no agent running |
| Environment | `APP_ENV=local`, `DB_HOST=127.0.0.1`, database `clinic_billing`, URL `localhost` (a local MySQL server that also hosts unrelated databases: a database-scoped `migrate:fresh` only affects `clinic_billing`) |
| Specialty support | **none**: `organizations` has no specialty; only `doctors.specialization` (free text). Dental is gated by permission only, in 4 places: `routes/modules/dental.php`, `routes/api.php` (treatment-plans), `config/nav/dental.php`, the Dental button on `patients/show`. Gating is therefore cheap and low-risk. |
| Dental assumptions outside the dental module | ~225 mentions: public website starter content (`config/website.php`: 6 dental treatments, "Dentistry that starts with listening"), schema.org type `Dentist` in the JSON-LD, `HaryaTeamSeeder` (a real clinic's team), default expense category "Dental materials", ~35 website/admin views, `config/gst_states.php` example text |
| Languages (Phase 9) | `lang/ta`, `lang/hi` (+ 2,140-line JSON each), `SetLocale`, `LocaleController`, `Locales`, `TranslationScanner`, `i18n:coverage`, `config/i18n.php`, `routes/modules/i18n.php`, 2 switcher partials, font partial, `I18nTest`, a migration adding `users.locale` and `patient_accounts.locale`, `Locales::pdfView` in 6 places; **3,863 `__()` wrappers in views, 513 in PHP, and 71 `window.t()` calls in JS (62 distinct strings; an earlier draft said 57, which was a miscount: corrected in section 15)** |
| Themes | **two separate systems**: staff app has 5 (`light, dark, navy, emerald, ambient`, 25 `[data-theme]` CSS blocks, `theme.js`, a topbar picker); the public website has its own engine (`ThemeService`, 4 presets, tones, glass, radius, fonts, motion, Appearance screen, `config/theme.php`, `ThemeTest`) |
| Inventory vs finance | ledger rows already store `unit_cost`, a signed `value_change` and `balance_after` (so historical valuation is intact); valuation is moving weighted average per item per branch; transfers move value at cost. **But inventory does not appear in profit and loss at all**: purchases and consumption are invisible to P&L, and the Phase 6 note leaves the expense-or-asset rule undecided. No purchase returns. |
| Fresh install | **every `migrate` inserts a placeholder organization "My Clinic" and "Main Branch"** (migrations 2026_10_25/26); 27 tests and the console fallbacks (`CurrentBranch`, `Branch::main()`) depend on it. `DatabaseSeeder` also loads the demo clinic whenever the environment is not production. |
| Menu | an admin sees **~50 entries** (28 core + 22 from modules); the sidebar is an icon-only rail (labels only on hover). |
| UI quality | current screens are already modern and consistent (teal brand, KPI tiles, empty states, breadcrumbs, a clear billing screen, working dark mode, mobile pass done). A rebuild is not warranted. |
| Storage | `storage/app/private` empty; `storage/app/public` 4.4 MB (website images, nothing patient-related); `storage/logs` 20 MB (safe to rotate); one stray `storage/app/test.png`. Nothing will be deleted without listing it first. |
| Stale statement in the request | "MySQL validation not yet completed": it was completed (4 MySQL-only bugs found and fixed, commit `bdc8377`). It will be repeated at the end on the transformed code. |

## 2. Verdict on each part of the request (original review; the owner's conditions in section 3 refine it)

| Part | Verdict | Notes |
| --- | --- | --- |
| 1-2 Understand and preserve everything | **DO** | audit done; regression gate = 1,028 tests on SQLite + MySQL after every stage |
| 3-5 Multi-specialty (shared core + optional modules) | **DO (changed)** | Specialty registry (enum + organization primary/additional specialties + enabled modules; **existing organizations are backfilled from their real dental usage, not blindly as Dental**, section 5.1), enforced server-side in routes, API, nav and views; super admin controls it. **Depth is calibrated**: dental stays as is; General Medicine, Physiotherapy, Eye care and Dermatology get a **template-driven consultation engine** (structured fields per specialty on the shared visit workflow, with progress tracking where it matters: physiotherapy sessions and pain scores) instead of four separate bespoke modules. ENT, Orthopaedics, Paediatrics, Gynaecology and Custom get the shared workflow plus specialty presets (services, departments, website wording), and the registry lets a real module be added later. No hospital-management claims. |
| 6 Inventory accounting | **DO (changed)** | Keep **moving weighted average** (reason: consumables, no lot-level selling price, already implemented, tested and historically stable; FIFO needs lot costing everywhere and adds risk for no benefit here; batch tracking stays for expiry). Purchases are inventory **asset** (never an expense). **Consumption, damage, expiry and downward corrections become an automatic "Inventory consumed" cost, shown on the billed (accrual) basis only, never as a cash payment** (section 6); transfers never create expense; add **purchase returns** (valued at the current moving average, see section 6); add an **inventory reconciliation report** (opening + purchases - returns - consumption +/- adjustments = closing, per branch and organisation). Default expense category "Dental materials" is replaced with "Clinical supplies (not tracked in stock)" plus an on-screen warning to avoid double entry. **Not done**: reducing a supplier "liability": the app has no accounts-payable module, so a return reduces stock and value only (a supplier credit-note reference is stored for information). |
| 7 English only | **DO** | remove all locale machinery, Tamil/Hindi files, the locale columns (new reversible migration; the old migration file is kept), the font partial, the coverage command and its test. **Keep the `__()` wrappers** (they return the English text; removing 4,400 calls is churn with regression risk and no user benefit). PDFs stop using `Locales::pdfView`. The JavaScript helper is **not** swapped for an identity function: every call is reviewed and replaced by its English text (section 15). INR, GST, Indian dates, Asia/Kolkata stay. |
| 8 Two themes | **DO** | one token-based system with exactly Light and Dark and a persistent switcher; delete navy/emerald/ambient and the website theme engine (`ThemeService`, presets, Appearance screen, `config/theme.php`, `ThemeTest`). The website follows the same light/dark. Clinic **logo and one brand accent colour** stay as *branding* (not a theme): see section 15. |
| 9 Premium UI/UX | **DO (changed)** | a **polish pass on the existing design system**, not a redesign: labelled, grouped, specialty-aware sidebar (~50 entries down to about 25-30 visible per role), empty-state audit, a first-run "Setup guide" checklist, dashboard blocks by role/specialty, consistent forms, another mobile/tablet overflow measurement. **Skipped**: a notification bell (no notification system exists; the dashboard "Needs attention" already covers overdue EMI, missed follow-ups, dues and, after this work, low stock). |
| 10 Fresh local database | **DO, last** | the local identity is verified from `.env`. Order: finish and test the code first; then (a) save a restorable dump to a git-ignored folder, (b) `migrate:fresh` on `clinic_billing` only, (c) system seeders only (permissions, super-admin mechanism), **no demo data**: `DatabaseSeeder` stops loading `DemoDataSeeder` and `HaryaTeamSeeder` (classes stay for explicit use and tests). See section 4 about the placeholder organization. Uploaded files: list first, delete nothing blindly. |
| 11 First-time onboarding | **DO** | super admin creates the clinic (exists) + chooses specialty -> presets seeded (departments, service catalogue with editable fees, inventory categories, expense categories, specialty consultation template) -> clinic admin's first login shows a Setup guide (branch details, doctors, employees, services and fees, inventory categories, billing settings) |
| 12-13 Security / code quality | **DO** | no new surface except specialty gating, which gets server-side tests (web + API); composite index review with `EXPLAIN` on MySQL |
| 14 Testing | **DO** | keep the 1,028; add specialty, gating, inventory-accounting (no double counting), onboarding, theme and English-only tests; MySQL validation again on a throwaway database with the proven procedure (including parallel-process checks for the new stock and return paths) |
| 15 Deployment preparation | **DO** | `docs/DEPLOYMENT.md` (checklist, backup/restore, rollback, scheduler, queue, HTTPS, storage, Razorpay, subdomains), `.env.example`, README and PROJECT_DOCUMENTATION; **no deployment** |
| 16 Execution strategy | **DO** | waves of agents in isolated git worktrees (the method that worked for phases 2-10), me as integrator, every stage a separate commit |

## 3. Owner conditions (revisions 2 to 4) and how each is met

| # | Condition | How it is met |
| --- | --- | --- |
| 1 | Placeholder clinic | section 4 |
| 2 | Specialties | section 5 (labelled honestly); **existing-organization classification and review: section 5.1** |
| 3 | Inventory accounting | section 6 (valuation rule, P&L treatment, tests) |
| 4 | English and themes | section 15 (JavaScript) and section 9b (destructive migrations); all `__()` wrappers stay; exactly Light and Dark; logo and one brand accent stay |
| 5 | UI/UX | labelled, grouped, collapsible, specialty-aware sidebar; no full redesign |
| 6 | Agent coordination | section 7 (one owner per file) and section 8 |
| 7 | Database reset | section 11 |
| 8 | Testing | section 12 |
| 9 | Approval gate | section 14 |

**Revision 3 corrections:**

| # | Correction | Where |
| --- | --- | --- |
| R1 | Do not classify every existing organization as Dental | 5.1: usage-based backfill with exact logic |
| R2 | Purchase-return valuation under mixed receipts; P&L cash vs billed; distinguish purchases, asset, consumption, cash | 6.1 to 6.4 and the added tests in 12 |
| R3 | Destructive migrations identified, data loss and rollback limits stated | 9 and 9b |
| R4 | One owner per file | 7 |
| R5 | `window.t()` reviewed, not swapped blindly | 15 |

**Revision 4 corrections:**

| # | Correction | Where |
| --- | --- | --- |
| V1 | Remove the "everyone becomes Dental" contradiction (sections 5 and 13) | 5, 5.1, 13 |
| V2 | Safer Dental preservation: no evidence means "suggest General Medicine, keep Dental available until reviewed"; nothing hidden before review | 5.1, 9, 12, 13, 14 |
| V3 | Placeholder detection over every organization-related table | 4 |
| V4 | Full consistency review (contradictions, migration order, ownership, tests, data loss, assumptions, scope) | 16 |
| V5 | Execution readiness and a single overall authorization | 14, 16 |
| V6 | Complete project scope preserved, intentional removals listed | 16.6 |

## 4. Placeholder clinic: how it is handled

**Today:** every `migrate` creates one organization (`2026_10_26_100000_create_organizations`: named after the old `hospital_name` setting, else "My Clinic", `max_branches` 1000) and one "Main Branch"; console code and 27 tests depend on it.

**Decision (kept temporarily, never shown as a real customer):**
- A new column `organizations.setup_state` (`placeholder` | `configured`) and a service `PlaceholderDetector` (owner A-2).
- **Detection is deliberately conservative: any doubt means `configured`.** Wrongly calling a real clinic a placeholder would hide or exclude real data; wrongly calling a placeholder "configured" only shows it as an ordinary customer. An organization is a **placeholder only if every one of these holds:**
  1. it is the **only** organization and its name is exactly "My Clinic" (a name taken from a changed `hospital_name` setting means someone configured it, so it is `configured`);
  2. **organization record unchanged:** `is_active`, `trial_ends_at` null, `paid_until` null, `price_per_branch` null, `grace_days` default, `notes` null, `max_branches` = 1000, and **no** rows in `organization_payments`, `subscription_orders` or `api_tokens`;
  3. **branches:** exactly one branch, "Main Branch", unmodified;
  4. **users:** no user other than a super admin;
  5. **zero rows for the organization in any business-record table.** The full list, derived from every table that carries `organization_id` (directly, or through its parent) in the 54 migrations: `patients`, `visits`, `invoices`, `payments`, `emi_plans`, `follow_ups`, `appointments`, `doctors`, `doctor_schedules`, `doctor_time_offs`, `employees`, `attendances`, `salary_payments`, `payroll_structures`, `payroll_runs`, `payroll_entries`, `expenses`, `expense_recurrings`, `inventory_items`, `inventory_stocks`, `inventory_batches`, `inventory_movements`, `inventory_purchases`, `inventory_transfers`, `inventory_suppliers`, `dental_findings`, `dental_plans`, `dental_plan_items`, `dental_notes`, `dental_attachments`, `patient_accounts`, `patient_medical_profiles`, `patient_conditions`, `patient_medications`, `patient_clinical_notes`, `patient_prescriptions`, `patient_documents`, `enquiries`, `website_articles`, `website_cases`, `website_events`, `website_photos`, `website_treatments`, `website_visits`, `number_sequences`;
  6. **configuration tables** (`departments`, `services`, `expense_categories`, `inventory_categories`) hold only rows that migrations or system seeders themselves create, matched by exact name from a fixed list (the A-2 agent derives the list from the migrations and seeders; any other row counts as evidence of use);
  7. **settings:** only the keys the system itself writes (`hospital_name` unchanged); any other key (billing, branding, website, GST, numbering) counts as evidence.
  `activity_logs` and `platform_activity` are ignored (audit noise written by logins; real activity always also leaves rows in the tables above).
- **Drift guard (test):** a test reads the database schema and fails if any table with an `organization_id` column is in neither the evidence list above nor an explicit "ignored" list, so a future table can never silently be left out.
- **Live re-check:** setup_state alone is never trusted. The "Setup pending" badge and every exclusion apply only while `setup_state = placeholder` **and** the detector still finds the organization empty; the moment any evidence appears the organization is switched to `configured` and stays so.
- The platform "Customers" screen shows a placeholder with a **"Setup pending"** badge and **excludes it from customer counts, revenue, subscription reminders and overdue handling** until configured.
- **Editable through setup:** the super admin presses "Set up this clinic" (a form reusing the new-clinic form: name, specialty, branch details, first clinic admin). That renames the organization, sets the specialty, applies the specialty presets, creates the clinic admin, and sets `configured`. Creating a second organization instead stays possible (it makes the first one `configured` automatically if it has evidence, otherwise it stays a placeholder until set up).
- **No demo data on a fresh install:** `DatabaseSeeder` loads only permissions and the system defaults. `DemoDataSeeder` and `HaryaTeamSeeder` stay in the code for tests and explicit use but are never run by default.
- **No known-password admin by default:** `AdminUserSeeder` creates a clinic admin only when `ADMIN_EMAIL` is explicitly set in `.env`. The platform owner is created with `php artisan clinic:make-owner`.
- Documented in `docs/DEPLOYMENT.md` and the README ("fresh installation": migrate, seed, make-owner, set up the first clinic).
- The 27 tests that call `Branch::main()` keep working unchanged.
- **Tests:** a placeholder with a single row in each listed table is `configured` (one test per table, generated from the list); an org with a changed name, a second branch, a paid subscription, an API token, a non-default setting or a custom service is `configured`; a pristine post-migration install is `placeholder`; a pristine install after the reset sequence of section 11 is `placeholder`; adding a patient flips a placeholder to `configured` permanently.

## 5. Specialty architecture and what "supported" means

One shared core plus a **Specialty registry**: `App\Enums\Specialty` (10 values), `organization_specialties` (primary + additional, enabled flag), middleware `specialty:<key>`, a Blade `@specialty` directive, the same check in API routes and in the sidebar. Enforced on the server (a hidden module's URL returns 404/403), controlled by the super admin (and visible to the clinic admin read-only).
**Existing organizations are classified from their real usage, never blindly (section 5.1), and nothing an existing organization can use today is hidden before the super admin has reviewed it.**

Separation rule: **specialty-specific fields live only in a specialty's own template/module**. The shared tables (`visits`, `patients`, `invoices`, ...) get no specialty columns.

| Specialty | What is implemented | Label used in UI/docs |
| --- | --- | --- |
| Dental | everything already built (chart, tooth records, plans, billing from plans), unchanged, shown only when Dental is enabled | **Full module** |
| Physiotherapy | assessment template (body region and side, pain 0-10 at rest and on activity, range of motion by joint and side, strength 0-5, functional limits, goals) **plus a therapy plan and session tracker** (planned sessions, per-session pain before/after, modalities, exercises given as text, notes) with a **progress chart of pain over sessions** | **Structured template + tracker** |
| General Medicine | vitals (BP, pulse, temperature, SpO2, respiratory rate, weight, height with automatic BMI, optional blood sugar), complaint, history, examination, diagnosis, advice, plan, follow-up date (creates a follow-up); prescriptions reuse the Phase 4 prescription records | **Structured template** |
| Eye care | visual acuity (unaided, with glasses, pinhole; right/left), refraction (sph, cyl, axis, add; right/left), IOP, slit-lamp and fundus notes, diagnosis, spectacle prescription with a printable view | **Structured template** |
| Dermatology | complaint and duration, site, lesion morphology (type, size, colour, distribution), diagnosis, treatment plan, repeating **procedure log**; photos use the Phase 4 clinical documents | **Structured template** |
| ENT, Orthopaedics, Paediatrics, Gynaecology, Custom | the shared consultation form (complaint, history, examination, diagnosis, plan) + specialty presets (services, departments, website wording). **Not** a full module. A real module is added later by dropping a template file in `config/consultation_templates/<key>.php` | **Basic template (extensible)** |

Nothing in the product or documentation will describe a "Basic template" specialty as fully implemented, and the system is not described as a hospital management system.
Templates are config definitions (field type, label, unit, range, validation) validated server-side; data is stored as JSON with a template version so old records stay readable when a template changes.

### 5.1 Existing organizations: usage-based backfill with review before any hiding

**Facts from the code (no database was queried):** permissions are global spatie roles (no teams), so `dental.view` says nothing about one organization and is **not used as a signal**. `doctors`, `departments` and `services` are organization-scoped models, and dental data is organization-scoped (`dental_findings`, `dental_plans`, `dental_notes`, `dental_attachments`; `dental_plan_items` via its plan), so real usage **is** measurable. Today every organization sees the Dental menu, patient button, routes and API. **Absence of dental records does not prove an organization never used Dental** (it may be about to, or have used paper), so absence alone never hides anything.

**New state, `organizations.specialty_state`:** `unconfigured` (the placeholder, nothing chosen) | `pending_review` (an automatic suggestion that no human has confirmed) | `confirmed` (decided by evidence or by a super admin).
**The gating rule (the safety net):** a **legacy module** (today only Dental) is available to an organization when it is enabled for it **or** its state is `unconfigured` or `pending_review`. Gating therefore only ever restricts organizations that were **confirmed**. New modules (consultation templates, physiotherapy tracker) are gated normally, since nothing exists for them yet.

**Exact backfill logic** (migration `2027_01_02_100002`, after `setup_state`; plain `DB::table` queries, no models; idempotent: it only touches organizations whose `specialty_state` is still unset; it never deletes or disables anything):

```
for each organization O (ordered by id):
  # E1  real dental records, including voided/cancelled ones (clinical history)
  records = EXISTS dental_findings | dental_plans | dental_notes | dental_attachments  WHERE organization_id = O
  # E2  dental configuration (case-insensitive substring)
  terms   = dental, dentist, orthodont, endodont, periodont, prosthodont, pedodont, oral, maxillofacial, implant, tooth, teeth
  config  = EXISTS doctors WHERE organization_id = O AND specialization LIKE any(terms)
         OR EXISTS departments WHERE organization_id = O AND name LIKE any(terms)
         OR EXISTS services WHERE organization_id = O AND (name OR category) LIKE any(terms + root canal, scaling, extraction, crown, denture, braces, aligner)
         OR EXISTS website_treatments WHERE organization_id = O AND (title OR category) LIKE any(terms)
  # E3  placeholder: the detector of section 4 (setup_state = placeholder)

  if records OR config:   primary = dental         ; dental enabled ; state = confirmed       ; source = backfill_usage | backfill_config
  elif placeholder:       primary = NULL           ; nothing enabled; state = unconfigured    ; source = backfill_untouched
  else:                   primary = general_medicine (suggested); dental ALSO enabled ; state = pending_review ; source = backfill_unreviewed
```

- **Never hide before review:** in the last branch Dental stays enabled (as a real `organization_specialties` row, `source = backfill_unreviewed`) and the gating rule keeps legacy modules open while `pending_review`. All existing dental records and functionality are untouched in every branch.
- **Review flow (super admin screen, owner A-2):** lists every `pending_review` organization with the evidence counts it found (dental records: 0, doctors, services...). Actions: **Confirm General Medicine and keep Dental**, **Confirm and disable Dental** (a confirmation dialog states the number of dental records; **refused if the organization has any dental record**, since disabling would orphan clinical history; it can only be disabled when there are none), or choose another specialty. Only a confirmation changes the state to `confirmed`. A dashboard banner shows "N clinics need specialty review". The read-only `specialty:backfill-report` command prints the same list.
- Where a doctor's free-text specialization hints at another specialty (for example "physiotherapist"), nothing is auto-enabled; the suggestion appears on the review screen.
- An organization with no enabled specialty and state `unconfigured` sees the shared core plus the legacy modules (Dental) until set up; this keeps the placeholder-dependent tests and the Phase 2 dental tests working **unchanged** (the earlier idea of a test helper to enable Dental is dropped).
- **Tests (one fixture per branch):** voided finding only → dental/confirmed; dental plan → dental/confirmed; doctor "Orthodontist", no records → dental/confirmed (config); department "Dental" → dental/confirmed; service "Root canal" → dental/confirmed; website treatment "Dental implants" → dental/confirmed; org with patients, invoices, a doctor "Physician" and no dental evidence → general_medicine **and** dental enabled, state `pending_review`, Dental routes, menu and API **still reachable**; the same org after "Confirm and disable Dental" → Dental routes 404/403, records intact; disabling refused when a dental record exists; the pristine placeholder → unconfigured, Dental reachable; tenant isolation (one org's records never enable another); the migration run twice changes nothing; an org that already has a state is never overwritten; `down()` removes the added rows and columns only.

## 6. Inventory accounting design (documented before implementation)

**Principle:** inventory is an **asset**. Purchases never hit the P&L while the goods are in stock. Cost reaches the P&L only when stock leaves for a cost reason (consumed, damaged, expired, lost, counted short). Four things are always kept apart: **(1) purchases** (stock received, memo), **(2) the inventory asset** (stock value at closing, memo), **(3) the consumption cost** (an accrual cost, billed basis only) and **(4) cash payments** (the existing approved expenses). **Valuation: moving weighted average per item per branch** (already implemented; quantities are stored in thousandths, money in integer paise). Every ledger row keeps `unit_cost`, a signed `value_change` and `balance_after`; rows are append-only, so history never changes.

### 6.1 Exact quantity and value calculation (mixed receipts)

State per item and branch: quantity `Q` (milli-units) and value `V` (paise); average = V / Q. Receipts are **blended into one pool**; individual receipts are not tracked as separate cost layers (batch numbers exist for expiry, not for cost).

| Operation | Quantity | Value moved | New state |
| --- | --- | --- | --- |
| Receipt of `q` at cost `c` | +q | +round(q x c) | Q+q, V+value |
| Any outflow of `q` (usage, write-off, adjustment out, count short, **purchase return**, transfer out) | -q | **if q = Q: all of V** (so no paisa is stranded); otherwise `round_half_up(V x q / Q)`, integer arithmetic, same helper as today | Q-q, V-value |
| Usage reversal of a past usage row | +q (that row's q) | +that row's **original `value_change`** (linked, once only) | Q+q, V+value: the average blends |
| Transfer A to B of `q` | A: -q, B: +q | A's outflow value (rule above); **the same value** enters B | B's average blends |

**Purchase return rule (the correction):** the stock leaves at the **current moving average**, not at the cost of the receipt being returned, because after mixing there is no single "that purchase's stock" to take out: valuing it at the receipt cost would leave the average wrong for everything that remains. Therefore:
- **Quantity returned** `r` must satisfy `r <= quantity received on that purchase line - already returned on that line` **and** `r <= Q` (stock that was consumed cannot be returned; the screen says how much can still be returned and why).
- **Carrying value removed** = outflow rule above for `r` (that is `round(V x r / Q)`, or all of `V` if `r = Q`).
- **Supplier credit value** = `r x purchase line cost` (what the supplier credits; informational: there is no accounts-payable module).
- **Price difference** = supplier credit value - carrying value removed. It is **not** hidden: it is posted as the explicit P&L item "Purchase return price difference" (positive = gain, negative = loss) in the Inventory block. If equal, the return has no P&L effect at all.
- The ledger row is `purchase_return` (-r, -carrying value) and stores the credit value and difference in its context columns (new migration), linked to the return document.

**Worked example (all paise, milli-units omitted for readability):**
1. Buy 10 @ 100 -> Q=10, V=1,000. Buy 10 @ 120 -> Q=20, V=2,200 (average 110).
2. Consume 5 -> value out 5 x 110 = 550 -> Q=15, V=1,650 (average still 110). Consumption cost = 550.
3. Return 4 from the second purchase (cost 120): carrying out = 4 x 110 = 440 -> Q=11, V=1,210. Credit = 4 x 120 = 480. Price difference = +40 (gain).
4. Reverse the usage of step 2 (original value 550, quantity 5): Q=16, V=1,760 (average 110). Consumption cost becomes 0 and the reversal is the same 550.
5. Transfer 6 to branch B: out at 110 = 660 -> A: Q=10, V=1,100; B: Q=6, V=660. Organization total value unchanged at 1,760; no P&L effect.
6. Complete depletion at A: consume 10 -> q = Q so value out = all remaining 1,100 -> Q=0, V=0 exactly.
Each step is a test with these exact numbers (section 12).

### 6.2 Event table

| Event | Ledger movement | Inventory asset | P&L (billed basis) | Notes |
| --- | --- | --- | --- | --- |
| Purchase **received** | `receipt` (+qty, +value at cost) | increases | **none** | memo "stock purchased in period"; cash paid is not a cost of this period |
| Purchase **ordered, not received** | none | none | none | cancellable with a reason |
| Purchase **return** | `purchase_return` at **current average** (6.1) | decreases | only the **price difference** (6.1) | limited by the line and by stock on hand |
| **Consumption** | `usage` at current average | decreases | **cost: "Inventory consumed"** | |
| **Usage reversal** | `usage_reversal` (+ at the original value), linked, once | increases | **reduces** "Inventory consumed" by the same value | original row never edited |
| Write-off: damaged / expired | `damaged` / `expired` | decreases | cost: "Write-offs" | reason required; expired lots only written off |
| **Adjustment in** (opening, found) | `adjustment_in` at given cost | increases | none | reconciliation shows it as "opening / other additions" |
| **Adjustment out** | `adjustment_out` | decreases | cost: "Write-offs" | reason required |
| **Count correction** short / over | `correction_out` / `correction_in` | decreases / increases | cost / reduces: "Count differences" | |
| **Branch transfer** | `transfer_out` + `transfer_in`, same value, one transaction | per branch moves, **organization total unchanged** | **none at any level** | |
| **Cancellation** | never an edit or delete: reversal rows (see above) | per the reversal | per the reversal | each audited with a reason |

### 6.3 What the existing P&L columns mean, and the clarified treatment

Today (`ProfitLossService`): both columns subtract the **same** approved manual expenses (by `expense_date`); they differ on the **revenue** side only.
- **Cash column ("Net operating result", headline):** revenue = money **received** (payments by `payment_date`) minus approved expenses.
- **Billed column (accrual):** revenue = **invoiced** (grand total of non-cancelled invoices by `invoice_date`) minus the same approved expenses. Billed money may not be received yet.
- Memo lines (outstanding, pending expenses, salary paid) are never netted. Inventory is currently invisible in both.

**Clarified treatment (what changes and what does not):**
- **The cash column is not changed.** Consumption is not a payment, so it is **never** subtracted there. Cash definition stays: money received minus approved expenses paid.
- **The billed (accrual) column gains one block "Inventory cost"**: consumed (net of reversals) + write-offs + count differences (net) + purchase-return price difference, taken from the ledger by `occurred_on`. This is a cost of goods used in the period, matched to the revenue billed in the period. Billed net = billed revenue - approved expenses - inventory cost.
- **New memo lines (never netted):** "Stock purchased in the period (value received)", "Opening and closing stock value", "Purchase returns (credit value)". Purchase **payments** are not tracked in the app, so the report states plainly that supplier payments are outside the cash column; if a clinic records a supplier payment as a manual expense it appears (as today) in both columns and the form warns about the double-count risk with the "Inventory consumed" cost.
- The organization figure is exactly the sum of its branches; the figures are derived from ledgers, never stored.
- Existing clinics will see billed profit fall by the stock they actually used. That is the intended correction and it is its own labelled line.

### 6.4 Preventing double counting and reconciliation
(1) a purchase never creates an expense or a cost; (2) P&L costs = approved manual expenses (costs **not** tracked in stock) + the Inventory block (billed basis only); (3) the default expense category "Dental materials" becomes "Clinical supplies (not tracked in stock)" and the expense form warns when chosen; (4) every figure is derived from the ledger; (5) transfers net to zero at organization level.
**Reconciliation report (per branch and organization, any date range):** opening value + receipts + adjustments in + corrections over + usage reversals - purchase returns (carrying value) - consumption - write-offs - corrections short - adjustments out = closing value, and closing value must equal the stock table; any mismatch is flagged.
**MySQL safety:** every new write path locks first and creates only when missing (the pattern from the MySQL validation); parallel-process checks are repeated for returns, reversals and usage.

## 7. File ownership (one owner per file; resolved before any agent starts)

**Rules.** (1) Every shared file below has **exactly one owner for the whole programme**. (2) Any other agent that needs a change in it sends the owner a one-line request through me; the owner applies it and mentions it in its report. (3) Where the owner differs by wave, the later owner starts only after the earlier one is merged and finished, so two live agents never hold the same file. (4) New behaviour is delivered as new files wherever possible (drop-in contract, `docs/MODULE_CONTRACT.md`). (5) Agents work in separate worktrees and never touch the real database. (6) I (integrator) own `routes/web.php`, `bootstrap/app.php`, `bootstrap/providers.php` and `app/Providers/*`: agents ask, I edit at merge.

| Shared file / area | Owner | Notes for the others |
| --- | --- | --- |
| `app/Services/OrganizationService.php`, `app/Models/Organization.php`, `Platform/OrganizationController`, platform organization views and form requests (create, edit, specialty screen, "Set up this clinic", placeholder badge and counts), the `organizations.setup_state` migration and the backfill migration | **A-2** (all waves) | **B-2 does not edit them.** A-2 defines the contract `App\Contracts\AppliesSpecialtyPresets::apply(Organization, Specialty): void` (default no-op binding). B-2 implements it in its **own** class `App\Services\SpecialtyPresetApplier` and files `config/specialty_presets/*`; I bind it at merge. B-2 may send A-2 requests (for example "show applied presets on the edit screen") |
| Specialty registry: `app/Enums/Specialty.php`, `config/specialties.php`, `EnsureSpecialty` middleware (used by class name, so no alias edit is needed), the `@specialty` directive in its own `SpecialtyServiceProvider` (I add one line to `bootstrap/providers.php`), `routes/modules/dental.php`, the dental block of `routes/api.php`, `config/nav/*`, `patients/show.blade.php` (Dental button) | **A-2** | nobody else |
| `resources/views/partials/sidebar.blade.php` | **A-2** in wave A (specialty gating and removal of the `website.appearance*` entry that A-1 reports to me); **C-1** in wave C | C-1 starts after A-2 is merged |
| `topbar.blade.php`, `assets-head`, `assets-scripts`, `layouts/guest`, `portal/layout`, `portal/login`, `errors/404|500`, `profile/edit`, `website/layout`, `website/partials/theme-*`, `partials/i18n-*`, `public/js/theme.js`, `public/js/app.js`, `public/js/invoice-form.js`, `emi-form.js`, `modules/*.js`, `appointments/calendar.blade.php` (JS strings and locale only), locale and theme controllers/middleware/services/config/tests, `User` and `PatientAccount` models (locale fields only), `public/css/app.css` theme blocks | **A-1** in wave A | `app.css` and `topbar`/layouts pass to **C-1** in wave C, after A-1 is merged; `bootstrap/app.php` edits (remove `SetLocale`) are mine, requested by A-1 |
| `ProfitLossService`, `ExpenseMetrics`, `ExpenseCategoryService`, `ExpensesContributor`, inventory services, models, views and reports, expense form and P&L views, the inventory-return migrations | **A-3** | exposes `InventoryAlertService::summary()` for the dashboard; does not edit the dashboard |
| `visits/show.blade.php` (one panel include), consultation module files, consultation and therapy migrations | **B-1** | |
| Website controllers, services and views, `config/website.php`, `config/specialty_presets/*`, `SpecialtyPresetApplier`, seeders (`DatabaseSeeder`, `AdminUserSeeder`, `HaryaTeamSeeder`, `DemoDataSeeder`), `dashboard/_setup-guide.blade.php` (new partial) | **B-2** | `dashboard/index.blade.php` is C-1's: B-2 provides the partial, C-1 includes it |
| `dashboard/index.blade.php`, `public/css/app.css` (after A-1), `mobile.css`, empty states, layout polish, sidebar (wave C), the composite-index migration | **C-1** (wave C only) | |
| `docs/DEPLOYMENT.md`, `.env.example`, README, PROJECT_DOCUMENTATION | **C-2**; I add the final results at the end | |
| `docs/transformation/PLAN.md`, `docs/mysql-validation.md` additions | me | |
| Existing tests | the agent owning the feature under test edits the test only for setup (never weakening an assertion); deleted tests are listed in the report | |

## 8. Waves, agents and gates

| Wave | Agent | Responsibility | Depends on |
| --- | --- | --- | --- |
| **A** (parallel) | **A-1 Cleanup** | (1) English only: remove locale machinery, Tamil/Hindi files, locale columns (destructive: section 9b), font loader, coverage command and test; keep `__()`; PDFs stop using `Locales::pdfView`. (2) JavaScript strings replaced by reviewed English text (section 15), not an identity helper. (3) Two themes: one token system with Light and Dark and a persistent switcher; delete navy/emerald/ambient and the website theme engine and Appearance screen; keep logo and one `brand_accent` setting; website follows light/dark. Two separate commits. | none |
| A | **A-2 Specialties** | `Specialty` enum, `organization_specialties` + primary specialty + `specialty_state`, the **usage-based backfill and the super-admin review screen (5.1)**, the `PlaceholderDetector` (section 4), `specialty` middleware, `@specialty`, gating in routes, API, sidebar and Dental button, **all organization service/controller/views/requests work incl. `setup_state`, the "Set up this clinic" action and the preset contract (section 7)**, `config/specialties.php`, tests | none |
| A | **A-3 Inventory accounting** | everything in section 6: purchase returns valued by 6.1, usage reversal, billed-basis inventory cost block and memo lines, reconciliation report, category rename + warning, simpler stock screens, tests | none |
| gate A | me | merge A-1, A-2, A-3 one at a time; full suite after each; resolve shared hunks; MySQL run of the touched classes; **no wave B until green** | |
| **B** (parallel) | **B-1 Consultations** | template-driven consultation engine, templates for General Medicine, Physiotherapy (+ plan and sessions), Eye, Dermatology, basic template for the others, API untouched | A-2 |
| B | **B-2 Website + onboarding** | specialty-configurable public website (copy, treatments, JSON-LD type), `config/specialty_presets/*`, onboarding (specialty -> presets seeded), setup guide partial, seeders cleanup, the `SpecialtyPresetApplier` behind A-2's contract (placeholder handling itself is A-2's) | A-2 |
| gate B | me | merge, full suite, MySQL touched classes, parallel-process checks for the new stock paths | |
| **C** | **C-1 UI polish** | labelled, grouped, collapsible, specialty- and role-aware sidebar; dashboard blocks (setup guide, low stock, needs attention) by role; empty-state and form audit; mobile and tablet overflow re-measurement | A, B |
| C | **C-2 Deployment docs** | `docs/DEPLOYMENT.md`, `.env.example`, backup/restore, rollback, scheduler, queue, HTTPS, storage, Razorpay, subdomains | A, B |
| **D** (me) | | full regression, **database reset (section 11)**, fresh-install and onboarding walk-through, MySQL validation on a throwaway database, final documentation and report | C |

Every agent reports in the standard format, lists every shared file it touched, and commits in its worktree. I read each diff stat and report, merge in the order above, and **do not start the next wave while anything fails**.

## 9. Expected migrations (old migration files are never modified; destructive ones are marked and described in 9b)

**Dependency order (enforced by the prefixes; each row needs the ones above it):** `setup_state` (needs `organizations`, `branches`, all business tables: all pre-existing) -> specialties and backfill (the backfill reads `setup_state`) -> inventory returns -> consultations. A-1's migrations are independent of the others.

| Prefix | Migration | Agent | Depends on | Kind |
| --- | --- | --- | --- | --- |
| `2027_01_01_100001` | drop `users.locale` and `patient_accounts.locale` | A-1 | existing `2026_12_09_100001` | **DESTRUCTIVE (data)**, see 9b |
| `2027_01_01_100002` | add the `brand_accent` setting per organization, **copied** from `site_theme.accent` (validated hex, else the default). Old `site_theme` and `site_theme_history` rows are **kept, no longer read** | A-1 | existing settings | data copy, non-destructive |
| `2027_01_02_100001` | `organizations.setup_state` (+ marks the untouched placeholder using the section 4 rules) | A-2 | existing | additive; data update |
| `2027_01_02_100002` | `organization_specialties` (with `source`), `organizations.primary_specialty`, `organizations.specialty_state`, then the usage-based backfill (5.1) | A-2 | `2027_01_02_100001` | additive; backfill writes data, disables nothing |
| `2027_01_05_100001` | `inventory_purchase_returns` and `inventory_purchase_return_items` | A-3 | existing inventory tables | additive |
| `2027_01_05_100002` | `inventory_movements.return_id` (nullable FK), credit-value and price-difference columns, index `(organization_id, occurred_on, type)` | A-3 | `2027_01_05_100001` | additive |
| `2027_01_05_100003` | rename the untouched default category "Dental materials" to "Clinical supplies (not tracked in stock)" | A-3 | existing expense categories | **data update**, see 9b |
| `2027_01_04_100001` | `visit_consultations` | B-1 | specialties (`2027_01_02_100002`) | additive |
| `2027_01_04_100002` | `therapy_plans`, `therapy_sessions` | B-1 | `2027_01_04_100001` | additive |
| `2027_01_06_100001` | composite indexes, only if MySQL `EXPLAIN` justifies them | C-1 | all above | additive |
New ledger movement types (`purchase_return`, `usage_reversal`) need no migration (the type column is a string). Each migration is also tested with `migrate:fresh` order (all in one run) and on the upgrade path (9b).

## 9b. Destructive migrations: complete list, data lost, rollback limits

**Audit result:** of the 54 existing migrations, only **one** changes structure destructively in `up()`: `2026_10_25_100300_allow_shared_patient_phone` (drops the unique index on `patients.phone`; no data is lost; its `down()` re-adds the unique index and **fails if two patients share a phone**, which is the normal case after the app has run). Every other `down()` drops tables or columns it created (standard, loses that data). None of these files is modified.

| Migration | What is lost or changed | Preserved | Rollback limit (stated, not hidden) |
| --- | --- | --- | --- |
| **A-1** `drop users.locale, patient_accounts.locale` | each login's remembered language (`en`/`ta`/`hi`). No business data. | n/a (English only afterwards) | `down()` re-adds both columns **empty**: the old values are **not recoverable** by rolling back. Real recovery = restore the pre-migration backup. **Schema reversible, data not.** |
| **A-1** brand accent | **nothing is deleted**: only a copy; the old `site_theme` (preset, base colours, tone, glass, radius, fonts, motion, `accent_dark`) and `site_theme_history` (up to 10 earlier versions) stay in `settings`, unread | the accent colour (as `brand_accent`), the logo and every other branding setting, untouched | `down()` deletes only `brand_accent`. Fully reversible. A later optional command (`settings:purge-legacy-theme`, **not run by default and not part of this programme**) would delete the old rows and is destructive; it needs your explicit approval |
| **A-3** category rename | the **label** of an untouched default category (matched by exact old name; a category you edited is not touched); expenses keep their category id | all expense rows | `down()` renames back only where the name still equals the new one; if you renamed it meanwhile, it is left alone (ambiguous) |
| **A-2** specialty migration and backfill | no data lost on `up()` (inserts only; nothing is disabled) | all | `down()` drops `organization_specialties`, `primary_specialty` and `specialty_state`: **specialty choices and review confirmations made after the migration are lost**; recovery = backup |
| **A-2** `setup_state` | an `UPDATE` marking the placeholder | all | `down()` drops the column: the flag is lost (harmless) |
| **A-3, B-1** new tables (`inventory_purchase_returns*`, `visit_consultations`, `therapy_*`) | none on `up()` | all | `down()` drops them: **everything recorded after go-live in those tables is lost**. After real use, rollback means restoring a backup, never `migrate:rollback` |

**Verification on a disposable database (before merge and again at the end), never the application database:**
1. Create `zz_clinic_migration_check_<timestamp>` (identity confirmed before and after, then dropped); the app's `.env` is not changed (connection overridden in the process environment only).
2. **Fresh path:** migrate everything, assert the schema.
3. **Upgrade path:** migrate to the pre-programme set, load fixtures (users and patient accounts with locales, organizations with `site_theme` including a custom accent, dental and non-dental organizations, the placeholder, default and edited expense categories), migrate to latest, assert: accent copied exactly for each organization, old theme rows still present, backfill result per organization as in 5.1, no row lost in the business tables (row counts before/after), category rename only where untouched.
4. **Rollback path:** `migrate:rollback` the programme's batches and migrate again; assert it matches the stated limits above (locale columns come back empty, `brand_accent` removed, specialty rows removed, new tables dropped).
5. Results go into `docs/transformation/MIGRATIONS_CHECK.md`. No destructive migration is described as "fully reversible".

## 10. Affected modules

Platform (customers, create/edit clinic, placeholder), organizations and settings, sidebar/topbar/layouts, dashboard, patient page and portal (specialty gating), visits (consultation panel), dental (gating only), inventory and expenses and P&L and the analytics contributor, reports, public website and SEO, onboarding and seeders, API (dental gating only), PDFs (locale helper removal), every view that carried theme or language controls, CSS/JS, tests and docs. **Untouched by design:** billing engine, payments, EMI, GST, payroll, attendance, audit log, subscription and Razorpay, tenancy scopes, authentication.

## 11. Local database reset protocol (done only after all implementation and regression testing)

1. Confirm `APP_ENV=local`; read the **active** connection and the exact database name from the running configuration, not just from `.env`; it must be MySQL on `127.0.0.1` and the name must be exactly `clinic_billing`.
2. Take a restorable backup with `mysqldump` of `clinic_billing` only, into a **git-ignored** folder (`storage/app/backups/`, ignored before the dump is written); verify it is readable (non-empty, complete header/footer, table count matches, and a trial restore into a throwaway database that is then dropped).
3. **Re-check the identity immediately before the reset** (environment, host, exact name).
4. `php artisan migrate:fresh` scoped to that connection only, then the system seeders only (no demo data), then verify: business tables empty, permissions present, placeholder organization in `setup_state = placeholder` **and** `specialty_state = unconfigured` (the detector of section 4 agrees), super-admin mechanism working.
5. Never touch `aureuserp`, any `vbedu*` database or any other database; no server-wide command is run; any uncertainty in steps 1 or 3 **stops the reset**.
6. Storage: list first, delete nothing blindly. Candidates to report: `storage/logs` (20 MB), `storage/app/test.png`; `storage/app/public` (4.4 MB, website images) is kept unless you say otherwise.

## 12. Testing gates

- Keep all 1,028 existing tests; none deleted or weakened; the placeholder-dependent tests keep working.
- After every merged agent: full SQLite suite. After each wave: MySQL run of the touched classes and the parallel-process checks. At the end: full MySQL suite on a throwaway database.
- New tests: specialty gating (web and API, per specialty and for a multi-specialty clinic), cross-tenant and cross-branch checks for every new table, consultation templates validation per specialty, therapy session progress, inventory accounting (every row of the section 6.2 table, no double counting, per-branch sum = organization total, P&L numbers on the worked example), **plus these dedicated cases using the exact numbers of 6.1:** multiple purchases at different costs (blended average 110); partial consumption (value 550, average unchanged); partial purchase return (carrying 440, credit 480, price difference +40, return refused above the line or above stock); a return after some stock has been consumed (refused above stock on hand, allowed within it); complete stock depletion (last outflow takes all remaining value, value exactly 0, also through a return of the full remainder); usage reversal (restores the original value once, a second reversal refused, average blends as computed); branch transfer (organization total unchanged, no P&L effect, destination average blends); the reconciliation equality after a long mixed sequence on both branches; **cash column unchanged by consumption** and billed column carrying the inventory cost; the existing-organization specialty backfill and review cases of 5.1 (including "nothing hidden while pending review" and "disable refused when dental records exist"); the placeholder-detector cases and schema drift guard of section 4; a **scope manifest** (route names, permission names and per-role menu entries captured before the programme; the test fails on any difference other than the intentionally removed items listed in 16.6), which protects billing, payments, EMI, GST, payroll, attendance, reports, audit, subscriptions, Razorpay, portal, API, tenancy and authentication; the migration upgrade/rollback checks of 9b; the JavaScript string checks of 15; placeholder handling and "Set up this clinic", onboarding presets, English-only (no locale routes, no language controls), exactly two themes with persistence, and a mobile overflow measurement table.

## 13. Risks

| Risk | Impact | Mitigation |
| --- | --- | --- |
| P&L now includes consumed stock | profit for existing clinics drops by what they actually used | by design; separate labelled line, memo of purchases, release note |
| Website look depends on server-generated theme variables | visual regressions on the public site | static tokens + brand accent; before/after screenshots in light and dark |
| Specialty gating could hide something an existing clinic uses | support issue | **nothing is hidden before review**: only `confirmed` organizations are gated; unreviewed ones keep Dental (5.1); evidence-based classification; disabling Dental is refused when dental records exist |
| Template-driven specialties are not full EMRs | over-claiming | labels "Structured template" / "Basic template", honest docs; extensible files |
| Shared-file conflicts between parallel agents | merge pain, lost edits | ownership table (section 7), disjoint drop-in files, merge one at a time with the suite after each |
| Removing languages is large in file count | missed leftovers | grep-based acceptance (no `locale`, `Locales`, `lang/ta`, `lang/hi`), a test that no language route or switcher exists |
| Account usage limit interrupts long agent runs (it happened once) | delays | resume by message; every agent commits as it goes |
| MySQL differences (the local server is version 26.7, not 8) | surprises in production | locked-first pattern; parallel-process checks; repeat on the production version before go-live |
| Database reset is irreversible without the backup | loss of local data | protocol in section 11; backup verified by a trial restore |
| UI polish touching 200+ views | regressions | CSS-first, surgical view edits, overflow measurement, full suite |
| `AdminUserSeeder` change | someone expects `admin@clinic.test` | documented; set `ADMIN_EMAIL` to restore; tests set it explicitly |
| Backfill classifies an organization wrongly | wrong suggestion | it is only a suggestion (`pending_review`), Dental stays enabled, review screen shows the evidence, banner and report remind the super admin |
| Purchase-return price difference surprises users | confusion | it is its own labelled line with an on-screen explanation and the worked example in the docs |
| Destructive locale-column migration | irrecoverable language choices | documented in 9b; no business value; backup protocol; verified on a disposable database |
| A real clinic misread as a placeholder | real data excluded from counts/reminders | conservative detector over every business table, any doubt = configured, live re-check, schema drift guard (section 4) |
| Review never done | clinics stay `pending_review` (Dental open, harmless) | banner, report and the go-live checklist; functionality never depends on it |
| Migration order mistakes | failed upgrade | explicit dependency table (section 9), fresh and upgrade runs on a disposable database |

## 14. Execution authorization (one overall approval, no routine phase-by-phase approvals)

**State:** no implementation has started: no application code changed, no migration run, no database touched or reset, no agent started.

**Giving the go-ahead once authorizes the whole programme** (waves A, B, C, D of section 8), executed continuously. I report briefly at each gate but do **not** wait for approval between waves. I stop and ask only on a **stop condition**:
1. a test failure I cannot resolve at its root (never skipped, weakened or deleted to pass);
2. any doubt about database identity or an attempt by anything to touch a database other than a disposable test database (and, at the very end only, `clinic_billing`);
3. a destructive effect not already listed in 9b;
4. a requirement that contradicts this plan.
Usage-limit or network interruptions are resumed, not treated as stop conditions.

**Boundaries that stay in force for the whole run:** agents never touch the real database (disposable `zz_*` databases only, identity confirmed before and after, then dropped); **no production deployment**; no secrets in source control; no demo data inserted; migration files never deleted or edited; storage inspected and reported before anything is removed; **the local database reset happens only at the very end, after the full regression and MySQL validation, with a verified backup and a successful trial restore** (section 11).

**Choices already decided (defaults you can still change when authorizing; they are not blocking questions):**
1. Organizations without dental evidence are suggested General Medicine **and keep Dental until a super admin confirms** (this replaces the earlier "hide" default).
2. The old website theme rows are kept unread (copy-only); deleting them is a separate command needing your later approval.
3. The two `locale` columns are dropped, with the limits stated in 9b.

**Decisions that genuinely need your attention:** none are blocking. For awareness: (a) existing clinics will see billed profit fall by the stock they actually used (6.3); (b) the website colour/font designer and the three extra staff themes are removed by design (16.6); (c) the final MySQL validation runs on the local server (version 26.7); repeat it on your production MySQL version before go-live.

## 15. JavaScript English-only cleanup (replaces "make `window.t` an identity helper")

**What I measured (read-only scan of `resources/` and `public/js/`, excluding vendor files):**
- **71 `window.t()` calls, 62 distinct strings** (the earlier "57" was a miscount; the plan figure is corrected).
- **All 71 arguments are quoted English sentences.** None is a translation key (no `a.b.c` or `UPPER_SNAKE` ids), none is computed or a template literal, none contains non-English characters. The Tamil/Hindi dictionary `lang/*/ui_js.php` is keyed by exactly those 62 English strings (62 keys, 0 unmatched in either direction). So replacing each call by its own text is lossless.
- Files: `public/js/app.js` (33 calls), `appointments/calendar.blade.php` (14), `invoice-form.js` (10), `modules/dental.js` (5), `records.js` (4), `emi-form.js` (3), `inventory.js`, `payroll.js` (1 each). Other locale hooks in JS: `window.I18N.fullcalendar` (calendar locale), `I18N.dt` (DataTables language) and `I18N.select2`, all set only when a non-English language was active.
- **Sentences assembled from fragments (the risky ones, reviewed by hand):** patient-search empty state in `app.js` (`No patient found for` + term, `Register` + term + `as a new patient`), the global-search status (`app.js` 125-127), the slot hint (`Free times for this doctor` + `(` + minutes + `min` + `):`), `Procedure` + number (`dental.js`), `Usual cost` + value (`inventory.js`), and the calendar "doctor is busy" dialog (`calendar.blade.php`, message + `Move it any...`).

**Approach (no blind swap):**
1. **Freeze first:** a small test records the 62 strings as a manifest (so nothing is silently dropped).
2. **Replace each of the 71 calls by its English literal** with a script that handles escaped quotes, then **read the full diff** (it is one mechanical edit per call).
3. **Review the fragment-assembled sentences above** one by one and fix spacing, punctuation and word order so each reads as natural English on its own (for example one template string per sentence instead of three joined fragments).
4. **Remove the machinery:** delete the `window.t` helper and `partials/i18n-js.blade.php`; the calendar uses `locale: 'en'`; DataTables and Select2 already default to English, so their language overrides go.
5. **Acceptance tests:** a PHP test fails the build if `window.t(` or `I18N` remains in any first-party JS or view; the manifest test confirms every one of the 62 strings still appears in the JS (as a literal); each affected screen is loaded in a browser (step 6).
6. **Browser check** (mandatory, with screenshots) for every affected screen: appointment calendar (buttons, empty state, shaded-time note, drag conflict dialog, offline error), invoice form (validation messages, confirm dialog, service search), EMI form, patient search and the "register as new patient" link, global search, booking and follow-up modals (error text), date/time pickers' placeholders, dental chart empty states and "Void this entry", prescription table headers, payroll reverse dialog, inventory usual-cost hint, confirm dialogs ("Are you sure?"). Console must be free of errors.
All existing user-facing functionality stays: nothing but the wording source changes.

## 16. Final consistency review and execution readiness (revision 4)

### 16.1 Contradictions found and fixed
| Found | Fixed |
| --- | --- |
| Section 5 said every existing organization becomes Dental; 5.1 said usage-based; section 13 repeated the old rule | one rule everywhere: section 5.1 (sections 2, 3, 5, 9, 12, 13, 14 aligned) |
| Section 2 verdict rows pointed to "decision 1/3" that no longer exist | now point to sections 4 and 15 |
| 5.1 planned a test helper to enable Dental in existing tests | dropped: unreviewed and unconfigured organizations keep legacy modules, so existing tests run unchanged |
| 5.1 (rev 3) hid Dental from organizations with no evidence | replaced: suggest, keep Dental available, hide only after confirmation |
| Placeholder detection (rev 2-3) checked five things | now every business table, organization record, subscriptions and settings (section 4) |
| Section 14 asked for approval at each stage | one overall authorization with explicit stop conditions |

### 16.2 Migration dependencies
The backfill used the placeholder definition that was created one migration **later**; fixed by moving `setup_state` first (`2027_01_02_100001`) and making the backfill `2027_01_02_100002`. The dependency table in section 9 lists what each migration needs; fresh-order and upgrade-order runs are tested. Migrations use raw `DB::table` queries and never depend on application classes, so later code changes cannot break old migrations.

### 16.3 File ownership
Rechecked every file named in sections 7 and 15:
- `config/nav/*`: A-2 owns the **existing** nav files (gating) and the registry. New modules (B-1 consultations, A-3 reports) add **their own new** `config/nav/<name>.php`, per the drop-in contract, so nobody edits another agent's file.
- `public/js/modules/*.js`: A-1 owns the **existing** files (JS strings) in wave A; B-1 adds **new** files only.
- Website files: A-1 owns `website/layout` and `website/partials/theme-*` in wave A; B-2 owns the other website files and starts only after A-1 is merged.
- `ExpenseCategoryService` and `InventoryAlertService` belong to A-3: B-2's presets and C-1's dashboard **call** them and never edit them.
- Organization service, controller, views and requests: A-2 for the entire programme (B-2 implements the A-2 contract in its own class).
- `routes/web.php`, `bootstrap/app.php`, `bootstrap/providers.php`, `app/Providers/*`: mine; agents send requests.
Result: no file has two live owners.

### 16.4 Acceptance tests (every risky area has one)
Specialty backfill and review, placeholder detector and drift guard, usage-based gating, inventory accounting cases, P&L cash vs billed, migration fresh/upgrade/rollback, JavaScript manifest and `window.t` removal, English-only and two-theme checks, plus the **scope manifest** (route names, permission names, per-role menu) and the unchanged full 1,028-test suite on SQLite and MySQL.

### 16.5 Data-loss register
Only these can lose data, each documented in 9b: locale columns (language preference, no business data); `down()` of the new tables and columns (data recorded after go-live); the optional, **not scheduled** theme purge command. The database reset (section 11) loses local data only after a verified backup and trial restore. Staff theme preferences (navy, emerald, ambient) live in each browser's `localStorage`; after the change they simply fall back to Light, with no server data affected.

### 16.6 Original features: preserved, and the complete list of intentional removals
**Preserved, with regression gates:** billing and invoices, payments, EMI, GST, payroll, attendance, expenses, inventory, reports and analytics, audit logs, subscriptions and Razorpay, patient portal, REST API, appointment calendar and doctor availability, dental module, clinical records and prescriptions, public website and enquiries, multi-branch tenancy and organizations, authentication and roles, PDFs (now English only), INR/GST/Indian dates. The API does not use the locale machinery (checked), so it is unaffected.
**Removed on purpose (per your instructions), nothing else:** Tamil and Hindi languages and all language controls and tooling; the staff themes navy, emerald and ambient; the website theme designer (presets, tones, glass, radius, fonts, motion, Appearance screen) with the logo and one brand accent colour kept; the default expense category name "Dental materials" (renamed).

### 16.7 Execution readiness checklist
| Requirement | Status in the plan |
| --- | --- |
| Parallel work only on independently owned files | sections 7 and 16.3; agents in separate worktrees; overlapping files have a single owner or sequential waves |
| Dependencies respected | wave B starts only after gate A (it needs the specialty registry); wave C after gate B; migration order in section 9 |
| Each wave integrated and tested before the next dependent wave | merge one agent at a time, full SQLite suite after each, MySQL run of touched classes and parallel-process checks after each wave |
| No agent touches the real database | every brief says so; disposable `zz_*` databases only, identity confirmed before and after |
| Reset only at the very end, after verified backup and trial restore | section 11, wave D, last step |
| No production deployment | boundary in section 14; only documentation (`DEPLOYMENT.md`) is produced |
