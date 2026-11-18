# Multi-specialty transformation: audit, analysis and plan (Stage 1)

Status: **plan only, no code changed, database not reset.** Verified baseline on commit `bdc8377`: 1,028 tests pass on SQLite, and 1,028 pass on MySQL (`docs/mysql-validation.md`).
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

## 2. Verdict on each part of the request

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

## 3. Execution plan

| Wave | Work | Agents | Depends on |
| --- | --- | --- | --- |
| A (foundation, parallel) | A1 remove languages; A2 two themes (staff + website); A3 specialty registry, organization specialty storage, server-side gating (web, API, nav, views), super-admin screen, tests | 3 | none |
| B (parallel) | B1 specialty consultation engine (General Medicine, Physiotherapy, Eye, Dermatology) + presets for the others; B2 inventory accounting (P&L integration, returns, reconciliation, simpler stock screens); B3 website made specialty-configurable + onboarding wizard, presets and Setup guide | 3 | A3 |
| C | UI/UX polish + mobile re-measurement; deployment documentation | 1-2 | A, B merged |
| D (me) | full regression on SQLite, local database reset (verified, dump first), fresh-install and onboarding verification, MySQL validation on a throwaway database, documentation update, final report | 0 | C |

Rules for every agent: work only in its own worktree; follow `docs/MODULE_CONTRACT.md` and `docs/agent/COMMON.md`; never touch the real database; report honestly; all existing tests stay green.

## 4. Decisions needed (defaults in bold; saying "go" accepts all of them)
1. **Placeholder organization on a fresh install**: keep "My Clinic / Main Branch" as an *editable first clinic* that the setup guide walks the owner through (the platform and 27 tests depend on it) **[default]**, or remove it and rewrite those dependencies (large churn, more risk).
2. **Specialty depth**: **template-driven consultation engine for the four named specialties + presets for the rest [default]**, or bespoke modules (several times the effort and review burden).
3. **Branding**: **keep logo + one brand accent colour per clinic [default]**, or logo only.
4. **Sidebar**: **labelled and expanded by default, collapsible [default]**, or keep the icon rail.
5. **Before the reset**: **save a restorable dump of the local database to a git-ignored folder, which you can delete afterwards [default]**, or reset without one.
