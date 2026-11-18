# Multi-specialty transformation: audit, analysis and plan (Stage 1)

Status: **revision 2 (owner conditions added). Plan only: no code changed, database not reset. Waiting for final approval.** Verified baseline on commit `bdc8377`: 1,028 tests pass on SQLite, and 1,028 pass on MySQL (`docs/mysql-validation.md`).
The request was reviewed line by line instead of executed blindly: each part below is marked **DO**, **DO (changed)** or **SKIP / DEFER** with the reason.

## 1. What the audit found

| Area | Fact (measured on the repository) |
| --- | --- |
| Git / agents | clean tree, branch `feature/phase-1-appointment-calendar`, no agent running |
| Environment | `APP_ENV=local`, `DB_HOST=127.0.0.1`, database `clinic_billing`, URL `localhost` (a local MySQL server that also hosts unrelated databases: a database-scoped `migrate:fresh` only affects `clinic_billing`) |
| Specialty support | **none**: `organizations` has no specialty; only `doctors.specialization` (free text). Dental is gated by permission only, in 4 places: `routes/modules/dental.php`, `routes/api.php` (treatment-plans), `config/nav/dental.php`, the Dental button on `patients/show`. Gating is therefore cheap and low-risk. |
| Dental assumptions outside the dental module | ~225 mentions: public website starter content (`config/website.php`: 6 dental treatments, "Dentistry that starts with listening"), schema.org type `Dentist` in the JSON-LD, `HaryaTeamSeeder` (a real clinic's team), default expense category "Dental materials", ~35 website/admin views, `config/gst_states.php` example text |
| Languages (Phase 9) | `lang/ta`, `lang/hi` (+ 2,140-line JSON each), `SetLocale`, `LocaleController`, `Locales`, `TranslationScanner`, `i18n:coverage`, `config/i18n.php`, `routes/modules/i18n.php`, 2 switcher partials, font partial, `I18nTest`, a migration adding `users.locale` and `patient_accounts.locale`, `Locales::pdfView` in 6 places; **3,863 `__()` wrappers in views, 513 in PHP, 57 `window.t()` in JS** |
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
| 3-5 Multi-specialty (shared core + optional modules) | **DO (changed)** | Specialty registry (enum + organization primary/additional specialties + enabled modules), enforced server-side in routes, API, nav and views; super admin controls it. **Depth is calibrated**: dental stays as is; General Medicine, Physiotherapy, Eye care and Dermatology get a **template-driven consultation engine** (structured fields per specialty on the shared visit workflow, with progress tracking where it matters: physiotherapy sessions and pain scores) instead of four separate bespoke modules. ENT, Orthopaedics, Paediatrics, Gynaecology and Custom get the shared workflow plus specialty presets (services, departments, website wording), and the registry lets a real module be added later. No hospital-management claims. |
| 6 Inventory accounting | **DO (changed)** | Keep **moving weighted average** (reason: consumables, no lot-level selling price, already implemented, tested and historically stable; FIFO needs lot costing everywhere and adds risk for no benefit here; batch tracking stays for expiry). Purchases are inventory **asset** (never an expense). **Consumption, damage, expiry and downward corrections become an automatic "Inventory consumed" expense** computed from the ledger's `value_change` and shown in P&L and the analytics contributor; transfers never create expense; add **purchase returns** (a ledger reversal, reducing stock and value); add an **inventory reconciliation report** (opening + purchases - returns - consumption +/- adjustments = closing, per branch and organisation). Default expense category "Dental materials" is replaced with "Clinical supplies (not tracked in stock)" plus an on-screen warning to avoid double entry. **Not done**: reducing a supplier "liability": the app has no accounts-payable module, so a return reduces stock and value only (a supplier credit-note reference is stored for information). |
| 7 English only | **DO** | remove all locale machinery, Tamil/Hindi files, the locale columns (new reversible migration; the old migration file is kept), the font partial, the coverage command and its test. **Keep the `__()` wrappers** (they return the English text; removing 4,400 calls is churn with regression risk and no user benefit). PDFs stop using `Locales::pdfView`. INR, GST, Indian dates, Asia/Kolkata stay. |
| 8 Two themes | **DO** | one token-based system with exactly Light and Dark and a persistent switcher; delete navy/emerald/ambient and the website theme engine (`ThemeService`, presets, Appearance screen, `config/theme.php`, `ThemeTest`). The website follows the same light/dark. Clinic **logo and one brand accent colour** stay as *branding* (not a theme): see decision 3. |
| 9 Premium UI/UX | **DO (changed)** | a **polish pass on the existing design system**, not a redesign: labelled, grouped, specialty-aware sidebar (~50 entries down to about 25-30 visible per role), empty-state audit, a first-run "Setup guide" checklist, dashboard blocks by role/specialty, consistent forms, another mobile/tablet overflow measurement. **Skipped**: a notification bell (no notification system exists; the dashboard "Needs attention" already covers overdue EMI, missed follow-ups, dues and, after this work, low stock). |
| 10 Fresh local database | **DO, last** | the local identity is verified from `.env`. Order: finish and test the code first; then (a) save a restorable dump to a git-ignored folder, (b) `migrate:fresh` on `clinic_billing` only, (c) system seeders only (permissions, super-admin mechanism), **no demo data**: `DatabaseSeeder` stops loading `DemoDataSeeder` and `HaryaTeamSeeder` (classes stay for explicit use and tests). See decision 1 about the placeholder organization. Uploaded files: list first, delete nothing blindly. |
| 11 First-time onboarding | **DO** | super admin creates the clinic (exists) + chooses specialty -> presets seeded (departments, service catalogue with editable fees, inventory categories, expense categories, specialty consultation template) -> clinic admin's first login shows a Setup guide (branch details, doctors, employees, services and fees, inventory categories, billing settings) |
| 12-13 Security / code quality | **DO** | no new surface except specialty gating, which gets server-side tests (web + API); composite index review with `EXPLAIN` on MySQL |
| 14 Testing | **DO** | keep the 1,028; add specialty, gating, inventory-accounting (no double counting), onboarding, theme and English-only tests; MySQL validation again on a throwaway database with the proven procedure (including parallel-process checks for the new stock and return paths) |
| 15 Deployment preparation | **DO** | `docs/DEPLOYMENT.md` (checklist, backup/restore, rollback, scheduler, queue, HTTPS, storage, Razorpay, subdomains), `.env.example`, README and PROJECT_DOCUMENTATION; **no deployment** |
| 16 Execution strategy | **DO** | waves of agents in isolated git worktrees (the method that worked for phases 2-10), me as integrator, every stage a separate commit |

## 3. Owner conditions (revision 2) and how each is met

| # | Condition | How it is met |
| --- | --- | --- |
| 1 | Placeholder clinic | see section 4 |
| 2 | Specialties | see section 5 (implementation levels are labelled honestly in the UI and docs) |
| 3 | Inventory accounting | design documented in section 6 **before** any inventory code is written; tests in section 12 |
| 4 | English and themes | all `__()` wrappers stay; language selection, translations, locale columns and the font loader go; exactly Light and Dark remain; clinic logo + one configurable brand accent colour stay |
| 5 | UI/UX | labelled, grouped, collapsible, specialty-aware sidebar; keep the components that are already good; consistent role-based pass for reception, doctor, clinic admin and super admin; no full redesign |
| 6 | Agent coordination | section 8 |
| 7 | Database reset | section 11 |
| 8 | Testing | section 12 |
| 9 | Approval gate | section 13 |

## 4. Placeholder clinic: how it is handled

**Today:** every `migrate` creates one organization ("My Clinic", or the old `hospital_name` setting) with no branch limit and one "Main Branch"; console code and 27 tests depend on it.

**Decision (kept temporarily, never shown as a real customer):**
- A new column `organizations.setup_state` (`placeholder` | `configured`). A new migration marks the organization as `placeholder` **only if** it is the single organization, still named "My Clinic", and has no patients, visits, invoices, appointments or users other than a super admin. Existing clinics with real data become `configured` (nothing changes for them).
- The platform "Customers" screen shows it with a **"Setup pending"** badge, and it is **excluded from customer counts, revenue, subscription reminders and overdue handling** until configured.
- It is **editable through setup**: the super admin presses "Set up this clinic" (a form that reuses the new-clinic form: name, specialty, branch details, first clinic admin). That renames the organization, sets the specialty, applies the specialty presets, creates the clinic admin, and flips it to `configured`. Creating a second organization instead stays possible.
- **No demo data on a fresh install:** `DatabaseSeeder` loads only permissions and the system defaults. `DemoDataSeeder` and `HaryaTeamSeeder` stay in the code for tests and explicit use but are never run by default.
- **No known-password admin by default:** `AdminUserSeeder` creates a clinic admin only when `ADMIN_EMAIL` is explicitly set in `.env` (today it always creates `admin@clinic.test` with a published local password). The platform owner is created with `php artisan clinic:make-owner`.
- Documented in `docs/DEPLOYMENT.md` and the README ("fresh installation": migrate, seed, make-owner, set up the first clinic).
- The 27 tests that call `Branch::main()` keep working unchanged.

## 5. Specialty architecture and what "supported" means

One shared core plus a **Specialty registry**: `App\Enums\Specialty` (10 values), `organization_specialties` (primary + additional, enabled flag), middleware `specialty:<key>`, a Blade `@specialty` directive, the same check in API routes and in the sidebar. Enforced on the server (a hidden module's URL returns 404/403), controlled by the super admin (and visible to the clinic admin read-only).
Existing organizations are migrated with **Dental as primary specialty** so no existing clinic loses anything.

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

## 6. Inventory accounting design (documented before implementation)

**Principle:** inventory is an **asset**. Purchases never hit the P&L while the goods are in stock. Cost reaches the P&L only when stock leaves for a cost reason (consumed, damaged, expired, lost, counted short). **Valuation: moving weighted average per item per branch** (already implemented: receipts add value at cost; every outflow takes the current average; an outflow that empties stock takes all remaining value so no paisa is lost; transfers move value at cost). Every ledger row keeps `unit_cost`, a signed `value_change` and `balance_after`, and rows are append-only, so history never changes.

| Event | Ledger movement | Inventory asset (stock value) | P&L | Other / notes |
| --- | --- | --- | --- | --- |
| Purchase **received** | `receipt` (+qty, +value at purchase cost) | **increases** | **none** | cash paid is not an expense; shown as a memo "purchases in period" |
| Purchase **ordered, not yet received** | none | none | none | can be cancelled (reason); nothing to reverse |
| Purchase **return** to supplier (new) | `purchase_return` (-qty, -value at the **purchase line's cost**) | **decreases** | **none** (it only undoes the purchase) | cannot return more than is on hand (consumed stock cannot be returned); supplier credit-note reference stored for information only (no accounts-payable module exists) |
| **Consumption** (treatment use) | `usage` (-qty, -value at current average) | decreases | **expense: "Inventory consumed"** = the value removed | |
| **Reversal of a usage entered by mistake** (new) | `usage_reversal` (+qty, +value at the **original usage cost**, linked to the original row; once only) | increases | **reduces** the consumed expense by the same value | original row is never edited or deleted |
| **Write-off**: damaged | `damaged` (-) | decreases | expense: "Write-offs" | reason required |
| **Write-off**: expired | `expired` (-) | decreases | expense: "Write-offs" | expired lots can only be written off |
| **Adjustment in** (opening stock, found, gifted) | `adjustment_in` (+ at the cost given) | increases | **none** | reason required; reconciliation shows it as "opening / other additions" so it is never mistaken for a purchase; gifts are not treated as income |
| **Adjustment out** (lost, removed by hand) | `adjustment_out` (-) | decreases | expense: "Write-offs" | reason required |
| **Count correction, short** | `correction_out` (-) | decreases | expense: "Count differences" | |
| **Count correction, over** | `correction_in` (+) | increases | **reduces** "Count differences" | |
| **Branch transfer** | `transfer_out` at branch A, `transfer_in` at branch B, same value (linked rows, one transaction) | A decreases, B increases, **organization total unchanged** | **none, at any level** | per-branch asset values move; no artificial expense |
| **Cancelled transaction** | never an edit or delete: unreceived purchase = cancel, no entry; received purchase = purchase return; usage = `usage_reversal`; transfer = an opposite transfer; adjustment = an opposite adjustment (each with a reason, each audited) | per the reversal | per the reversal | every reversal is a new, linked, audited ledger row |

**P&L change:** one automatic block "Inventory": consumed + write-offs + count differences (net), computed from the ledger by `occurred_on`, per branch and for the organization (the organization figure is exactly the sum of the branches). It appears identically in the cash and the billed columns, with a memo showing purchases paid in the period and the change in stock value, so the owner can see both the cash view and the cost view. Existing clinics will see profit change by the inventory they actually consumed: that is the intended correction and it is displayed as its own line, never merged silently.
**Preventing double counting:** (1) a purchase never creates an expense (a test asserts it); (2) P&L expenses = approved manual expenses (costs *not* tracked in stock) + the inventory block; (3) the default expense category "Dental materials" becomes "Clinical supplies (not tracked in stock)" and the expense form warns when it is chosen; (4) the P&L figures are derived from ledgers, never stored; (5) transfers net to zero at organization level (a test asserts it).
**Reconciliation report (per branch and organization, any date range):** opening value + receipts + adjustments in/found + corrections over + reversals - purchase returns - consumption - write-offs - corrections short - adjustments out = closing value, and the closing value must equal the stock table; a mismatch is flagged. A test asserts the equality after a long mixed sequence.
**MySQL safety:** every new write path locks first and creates only when missing (the pattern fixed in the MySQL validation); parallel-process checks are repeated for returns, reversals and usage.

## 7. Shared files and who owns them

Rule: **one owner per file per wave; anything else is a one-line request to the owner.** Agents work in separate git worktrees, use the drop-in files of `docs/MODULE_CONTRACT.md`, and never touch the real database.

| Shared file | Owner | Others |
| --- | --- | --- |
| `resources/views/partials/topbar.blade.php`, `assets-head`, `assets-scripts`, `layouts/guest`, `portal/layout`, `portal/login`, `errors/404|500`, `profile/edit`, `website/layout`, `website/partials/theme-*`, `bootstrap/app.php` (middleware list) | **A-1** | nobody else touches them in wave A |
| `resources/views/partials/sidebar.blade.php`, `config/nav/*`, `routes/modules/dental.php`, `routes/api.php` (dental gating), `patients/show.blade.php` (Dental button), `Organization` model, `OrganizationService`, platform org create/edit views and requests | **A-2** | A-1 may only delete the `website.appearance*` token in the sidebar website group: it tells me instead and I apply it at merge |
| `ProfitLossService`, `ExpenseMetrics`, `ExpenseCategoryService`, `ExpensesContributor`, inventory services/models/views/reports, expense form and P&L views | **A-3** | dashboard blocks are NOT edited by A-3: it exposes `InventoryAlertService::summary()` only |
| `visits/show.blade.php` (one panel include), consultation module files | **B-1** | |
| website controllers/services/views, `config/website.php`, `config/specialty_presets/*`, seeders (`DatabaseSeeder`, `AdminUserSeeder`, `HaryaTeamSeeder`, `DemoDataSeeder`), `OrganizationService` additions, `Platform/OrganizationController` and views, setup-guide partial `dashboard/_setup-guide.blade.php` | **B-2** | the dashboard page itself is C-1's |
| sidebar, topbar, layouts, `dashboard/index.blade.php`, `public/css/app.css`, `mobile.css`, empty states | **C-1** | wave C only |
| `docs/DEPLOYMENT.md`, `.env.example`, README, PROJECT_DOCUMENTATION | **C-2** (and me at the end) | |
| `routes/web.php` | **nobody edits it**: routes go in `routes/modules/*.php`; A-1 asks me to remove the appearance routes at merge | |
| `public/css/app.css` | A-1 deletes the theme blocks in wave A; no one else edits it until C-1 | |

## 8. Waves, agents and gates

| Wave | Agent | Responsibility | Depends on |
| --- | --- | --- | --- |
| **A** (parallel) | **A-1 Cleanup** | (1) English only: remove locale machinery, Tamil/Hindi files, locale columns, font loader, coverage command and test; keep `__()` and make `window.t` an identity helper; PDFs stop using `Locales::pdfView`. (2) Two themes: one token system with Light and Dark and a persistent switcher; delete navy/emerald/ambient and the website theme engine and Appearance screen; keep logo and one `brand_accent` setting; website follows light/dark. Two separate commits. | none |
| A | **A-2 Specialties** | `Specialty` enum, `organization_specialties` + primary specialty (existing orgs become Dental), `specialty` middleware, `@specialty`, gating in routes, API, sidebar and Dental button, super-admin screen, `config/specialties.php` (registry only), tests | none |
| A | **A-3 Inventory accounting** | everything in section 6: purchase returns, usage reversal, P&L inventory block, reconciliation report, category rename + warning, simpler stock screens, tests | none |
| gate A | me | merge A-1, A-2, A-3 one at a time; full suite after each; resolve shared hunks; MySQL run of the touched classes; **no wave B until green** | |
| **B** (parallel) | **B-1 Consultations** | template-driven consultation engine, templates for General Medicine, Physiotherapy (+ plan and sessions), Eye, Dermatology, basic template for the others, API untouched | A-2 |
| B | **B-2 Website + onboarding** | specialty-configurable public website (copy, treatments, JSON-LD type), `config/specialty_presets/*`, onboarding (specialty -> presets seeded), placeholder handling (section 4), setup guide partial, seeders cleanup | A-2 |
| gate B | me | merge, full suite, MySQL touched classes, parallel-process checks for the new stock paths | |
| **C** | **C-1 UI polish** | labelled, grouped, collapsible, specialty- and role-aware sidebar; dashboard blocks (setup guide, low stock, needs attention) by role; empty-state and form audit; mobile and tablet overflow re-measurement | A, B |
| C | **C-2 Deployment docs** | `docs/DEPLOYMENT.md`, `.env.example`, backup/restore, rollback, scheduler, queue, HTTPS, storage, Razorpay, subdomains | A, B |
| **D** (me) | | full regression, **database reset (section 11)**, fresh-install and onboarding walk-through, MySQL validation on a throwaway database, final documentation and report | C |

Every agent reports in the standard format, lists every shared file it touched, and commits in its worktree. I read each diff stat and report, merge in the order above, and **do not start the next wave while anything fails**.

## 9. Expected migrations (all additive and reversible; old migration files are kept)

| Prefix | Migration | Agent |
| --- | --- | --- |
| `2027_01_01_100001` | drop `users.locale` and `patient_accounts.locale` | A-1 |
| `2027_01_01_100002` | replace the website theme settings with one `brand_accent` setting (copies the old accent, deletes the old theme keys) | A-1 |
| `2027_01_02_100001` | `organization_specialties`, `organizations.primary_specialty`; existing organizations backfilled as Dental | A-2 |
| `2027_01_05_100001` | `inventory_purchase_returns` and `inventory_purchase_return_items` | A-3 |
| `2027_01_05_100002` | `inventory_movements.return_id` (nullable FK) and an index `(organization_id, occurred_on, type)` for P&L aggregation | A-3 |
| `2027_01_05_100003` | rename the untouched default category "Dental materials" to "Clinical supplies (not tracked in stock)" (data, idempotent) | A-3 |
| `2027_01_04_100001` | `visit_consultations` (visit, patient, doctor, specialty, template key and version, JSON data, status) | B-1 |
| `2027_01_04_100002` | `therapy_plans`, `therapy_sessions` | B-1 |
| `2027_01_03_100001` | `organizations.setup_state` (+ marks the untouched placeholder) | B-2 |
| `2027_01_06_100001` | composite indexes, only if `EXPLAIN` on MySQL justifies them | C-1 |
New ledger movement types (`purchase_return`, `usage_reversal`) need no migration (the type column is a string).

## 10. Affected modules

Platform (customers, create/edit clinic, placeholder), organizations and settings, sidebar/topbar/layouts, dashboard, patient page and portal (specialty gating), visits (consultation panel), dental (gating only), inventory and expenses and P&L and the analytics contributor, reports, public website and SEO, onboarding and seeders, API (dental gating only), PDFs (locale helper removal), every view that carried theme or language controls, CSS/JS, tests and docs. **Untouched by design:** billing engine, payments, EMI, GST, payroll, attendance, audit log, subscription and Razorpay, tenancy scopes, authentication.

## 11. Local database reset protocol (done only after all implementation and regression testing)

1. Confirm `APP_ENV=local`; read the **active** connection and the exact database name from the running configuration, not just from `.env`; it must be MySQL on `127.0.0.1` and the name must be exactly `clinic_billing`.
2. Take a restorable backup with `mysqldump` of `clinic_billing` only, into a **git-ignored** folder (`storage/app/backups/`, ignored before the dump is written); verify it is readable (non-empty, complete header/footer, table count matches, and a trial restore into a throwaway database that is then dropped).
3. **Re-check the identity immediately before the reset** (environment, host, exact name).
4. `php artisan migrate:fresh` scoped to that connection only, then the system seeders only (no demo data), then verify: business tables empty, permissions present, placeholder organization in `setup_state = placeholder`, super-admin mechanism working.
5. Never touch `aureuserp`, any `vbedu*` database or any other database; no server-wide command is run; any uncertainty in steps 1 or 3 **stops the reset**.
6. Storage: list first, delete nothing blindly. Candidates to report: `storage/logs` (20 MB), `storage/app/test.png`; `storage/app/public` (4.4 MB, website images) is kept unless you say otherwise.

## 12. Testing gates

- Keep all 1,028 existing tests; none deleted or weakened; the placeholder-dependent tests keep working.
- After every merged agent: full SQLite suite. After each wave: MySQL run of the touched classes and the parallel-process checks. At the end: full MySQL suite on a throwaway database.
- New tests: specialty gating (web and API, per specialty and for a multi-specialty clinic), cross-tenant and cross-branch checks for every new table, consultation templates validation per specialty, therapy session progress, inventory accounting (every row of the section 6 table, no double counting, transfers net to zero, returns and reversals, reconciliation equality after a long mixed sequence, per-branch sum = organization total), P&L numbers on a worked example, placeholder handling and "Set up this clinic", onboarding presets, English-only (no locale routes, no language controls), exactly two themes with persistence, and a mobile overflow measurement table.

## 13. Risks

| Risk | Impact | Mitigation |
| --- | --- | --- |
| P&L now includes consumed stock | profit for existing clinics drops by what they actually used | by design; separate labelled line, memo of purchases, release note |
| Website look depends on server-generated theme variables | visual regressions on the public site | static tokens + brand accent; before/after screenshots in light and dark |
| Specialty gating could hide something an existing clinic uses | support issue | existing clinics migrate as Dental primary; super admin can change; tests |
| Template-driven specialties are not full EMRs | over-claiming | labels "Structured template" / "Basic template", honest docs; extensible files |
| Shared-file conflicts between parallel agents | merge pain, lost edits | ownership table (section 7), disjoint drop-in files, merge one at a time with the suite after each |
| Removing languages is large in file count | missed leftovers | grep-based acceptance (no `locale`, `Locales`, `lang/ta`, `lang/hi`), a test that no language route or switcher exists |
| Account usage limit interrupts long agent runs (it happened once) | delays | resume by message; every agent commits as it goes |
| MySQL differences (the local server is version 26.7, not 8) | surprises in production | locked-first pattern; parallel-process checks; repeat on the production version before go-live |
| Database reset is irreversible without the backup | loss of local data | protocol in section 11; backup verified by a trial restore |
| UI polish touching 200+ views | regressions | CSS-first, surgical view edits, overflow measurement, full suite |
| `AdminUserSeeder` change | someone expects `admin@clinic.test` | documented; set `ADMIN_EMAIL` to restore; tests set it explicitly |

## 14. Approval gate

**No implementation has started.** Awaiting your final approval of this revision (sections 4-13). On approval I start wave A (three agents) and report at each gate.
