# Multi-specialty transformation: final report (plan revision 4, executed)

> **Note (current architecture).** This is a historical record. The public Harya website, its CMS, the Google reviews and the visitor log that this document sometimes mentions were later removed from this application: the website is now the separate static project `harya-website` (no database, no CMS), and this app serves a Coming soon page, a marketing site, the patient portal and the clinic and platform panels. Statements below about website pages, website tables or the website theme engine describe the system as it was then.

Branch `feature/phase-1-appointment-calendar`. Baseline `bdc8377` (1,028 tests). Result: **1,318 tests, 13,362 assertions, 0 failures on SQLite**; the full suite on a real MySQL server passed (1,315 tests at the time; 86 errors in a first run were all one SQLite-only test helper, fixed; one remaining error was a temp-file race between two suites run at once in the same folder, and its class passes alone). Test count grew by 290.

## Waves, agents and results
| Wave | Agent (model) | Result |
| --- | --- | --- |
| A | A-1 cleanup (Sonnet) | English only (Tamil/Hindi, locale columns, language tooling removed; 71 `window.t()` calls reviewed and replaced by English text, 62-string manifest test); exactly two themes (Light/Dark), one brand accent, theme designer removed. Two commits. |
| A | A-2 specialties (Sonnet) | Specialty registry, server-side gating (web, API, menu), usage-based backfill with `pending_review`, review screen, `PlaceholderDetector`, "Set up this clinic", clinic and platform screens. |
| A | A-3 inventory accounting (Sonnet) | Purchase returns at current moving average with price difference, usage reversal, billed-basis Inventory cost block, memo lines, reconciliation report, category rename. |
| B | B-1 consultations (Sonnet) | Template engine, General Medicine, Physiotherapy (+ therapy plans, sessions, pain chart), Eye care, Dermatology, basic template for ENT, Orthopaedics, Paediatrics, Gynaecology, Custom. |
| B | B-2 onboarding (Sonnet) | Presets for 10 specialties, seeders without demo data, `ADMIN_EMAIL` opt-in, setup guide. |
| C | C-1 UI polish (Sonnet) | Collapsible grouped sidebar, role-based dashboard, stock card, setup guide and review banner on the dashboard, empty-state actions. |
| C | C-2 deployment docs (Haiku) | `docs/DEPLOYMENT.md`, README, PROJECT_DOCUMENTATION, `.env.example`. |
| D | docs fact-check (Haiku) | Resolved ~30 "verify" markers against the code and corrected statements the code contradicted. |
| D | MySQL gate engineer (Sonnet) | Tooling, fresh/upgrade/rollback migration checks, parallel-process checks. Found defect D1. |
| D | MySQL full suite (Haiku) | Ran the suite on a throwaway database (its first run only captured the last 60 lines; I reran with the full log). |
| D | Browser QA x3 (Haiku) | Puppeteer on real Chrome against throwaway SQLite: found 5 defects and 2 minor ones; fixes verified in the browser. |
Integration by me: every branch reviewed by diff stat, merged one at a time, full suite after each; max two implementation agents at a time after the usage-limit interruption.

## Defects found by the final checks (all fixed and re-verified)
- MySQL parallel check: 6 simultaneous reversals of one usage row gave HTTP 500 for 5 of them (snapshot read before the lock). Fixed with a locking read plus unique-key backstop; verified on MySQL (1 success, 5 clean refusals, 0 errors per round).
- Browser: payment-over-total and item-discount messages were never shown as text; top-bar patient search lost fast-typed letters; page title showed `&amp;amp;`; the header wordmark was invisible in Light mode (caused by the new text wordmark); error pages lacked the icon font.
- Test helper `InsertsRawRows` used a SQLite-only `PRAGMA` (86 MySQL errors); now portable.
- Patient timeline listed dental events with 404 links for a clinic without Dental; now empty.

## Deviations from the plan (decided during execution)
1. A second organization makes an untouched "My Clinic" count as `configured` (stricter reading of rule 1: it must be the only organization). Any doubt means `configured`.
2. `specialty_state` NULL is treated as `unconfigured`; no `backfill_untouched` source rows are written (the placeholder gets no specialty rows).
3. Reversal needs `inventory.adjust`; purchase returns need `inventory.manage` (no new permission names). `inventory_movements.reversal_of_id` is UNIQUE (extra backstop).
4. The bundled "Harya Dental Care" logo is no longer shown: until a logo is uploaded the clinic name is the wordmark.
5. Migration verification is recorded in `docs/transformation/MYSQL_GATE.md` (not a separate MIGRATIONS_CHECK.md).
6. `AdminUserSeeder` creates a clinic admin only when `ADMIN_EMAIL` is set; `DatabaseSeeder` loads no demo data. `DemoDataSeeder` remains for explicit use.

## Database reset (local `clinic_billing` only), done last
Identity verified from the running configuration (`APP_ENV=local`, connection `mysql`, host `127.0.0.1`, database `clinic_billing`) and again immediately before the reset (the reset command aborts unless it sees exactly those values). Backup: `storage/app/backups/clinic_billing_pre_reset_20261118162543.sql` (Git-ignored folder, 352,637 bytes, 82 tables, no GTID statements). The first dump failed its trial restore (a `SET @@GLOBAL.GTID_PURGED` line), so it was set aside as `UNRESTORABLE_*` and a second dump taken with `--set-gtid-purged=OFF`; its trial restore into a throwaway database gave 82 tables with identical row counts in all tables (1,068 rows) and a matching invoice total; the throwaway database was dropped. Then `migrate:fresh --seed`: 88 tables, 63 migrations, 57 permissions, one placeholder clinic ("My Clinic", `placeholder`/`unconfigured`, Main Branch), every business table empty, no users, no locale columns. `aureuserp`, the `vbedu*` databases and all other databases were not touched. The older `UNRESTORABLE_` file is kept (nothing was deleted).

## Remaining items
- Create the platform owner (`php artisan clinic:make-owner you@example.com`), then set up the first clinic from the Customers screen.
- `APP_NAME` is the product name shown where no clinic name applies; set it to your product name in `.env`.
- Repeat the MySQL validation on the exact production MySQL version (local server is 26.7). Real-device mobile and screen-reader checks were not done.
- Not browser-tested at the interaction level: dragging on the calendar; the "Looking…" search state (too fast to capture).
- Preset fees and clinical wording are generic starter text: each clinic must review them. Basic-template specialties are not full modules.
