# MySQL validation (Phases 1-10)

Everything before this check had only been tested on SQLite. This document records what was run against a **real MySQL server**, what it found, and what was fixed.
All work used two throwaway databases (`zz_clinic_mysql_validation_<timestamp>_a` and `_b`) selected through environment variables and a separate PHPUnit file that forces the
connection; no migration, seeder or test was run against the application's own database, and `.env` was not changed.

## Environment
- MySQL server `26.7.0` (Homebrew build; the application targets MySQL 8, so **repeat this check on the exact version used in production**), InnoDB, `REPEATABLE-READ`,
  `sql_mode = ONLY_FULL_GROUP_BY, STRICT_TRANS_TABLES, NO_ZERO_IN_DATE, NO_ZERO_DATE, ERROR_FOR_DIVISION_BY_ZERO, NO_ENGINE_SUBSTITUTION`.
- Databases were created `utf8mb4 / utf8mb4_unicode_ci` (as the README says). The server's own default is `utf8mb4_0900_ai_ci`: always create the database with the collation explicitly.

## Migrations
| Check | Result |
| --- | --- |
| Upgrade path: previous version (Phase 1 code, 35 migrations) installed with demo data, then the 19 new migrations applied with the current code | all 19 applied in 3 s, pending 19 -> 0, **existing data unchanged** (same row counts and the same invoice total), default expense categories created for all 3 clinics (27 rows), new permissions present after `RolesAndPermissionsSeeder` |
| Fresh install: `migrate:fresh --seed` | 14 s, 82 tables, 54 migrations, 55 permissions, demo data seeded |
| Schema | all 82 tables InnoDB; one collation (`utf8mb4_unicode_ci`), no mixed-collation columns; 141 foreign keys on the new tables (17 cascade, 57 restrict, 67 set null); all intended unique keys present (`payroll_entries_one_live_per_month`, `inventory_stocks(branch_id,item_id)`, `expenses` recurring occurrence, `doctor_schedules`, `api_tokens`, purchase numbers, ...) |
| Indexes | every index the modules added exists and is offered to the optimizer for its query (payments by branch/date, invoices by doctor/date, appointments by doctor/day/time, inventory movements, expenses by branch/status/date, payroll key, patient number). On 25-row tables the optimizer rightly prefers a scan. |

## Test suite on MySQL (all 1,028 tests)
- First run: 59 errors + 10 failures. Triage: **65 were test pollution** (my scaffold test rebuilt the application mid-test; on MySQL that escapes the per-test transaction and leaves committed rows that later tests trip over),
  **4 were genuine MySQL differences** (below). After the fixes: **OK, 1,028 tests, 13,522 assertions, 0 errors, 0 failures** (also green on SQLite).

## Real parallel-process check (SQLite cannot do this)
Several PHP processes were released at the same instant against the same data (`FOR UPDATE` row locks are ignored by SQLite):

| Scenario | Before the fixes | After the fixes |
| --- | --- | --- |
| 8 bookings of one doctor slot | 1 booked, 7 refused cleanly | same |
| 8 stock usages of 3 pcs from 10 pcs | 3 succeeded (stock 1.000, never negative) but **5 crashed with MySQL deadlock 1213** | 3 succeeded, 5 refused with "Not enough ... 1 pcs in stock" |
| 6 payments of 40% of a balance | 2 recorded, 4 refused ("cannot exceed the balance") | same |
| 5-6 simultaneous payroll generations | 1 succeeded, **4 crashed with deadlock** (unique-key race) | 1 succeeded, others told "already generated"; no deadlock in 3 further rounds |
| 6 recurring-expense generations | 4 rows, none duplicated | same |
| 6 bills for one dental procedure | 1 invoice, 5 refused | same |
| 10-16 simultaneous patient registrations | **4 of 10 succeeded, 6 deadlocked** (no duplicate numbers) | 16 of 16, twice |
Data integrity held in every case, before and after (no duplicate numbers inside a clinic, no overdrawn stock, no overpaid invoice, one payroll entry per employee and month).

## Bugs found and fixed (all invisible on SQLite)
1. **Deadlocks creating counters and stock rows** (`NumberGenerator`, `SubscriptionService::nextInvoiceNumber`, `InventoryStockService::lockStock`): the code inserted the row with `insertOrIgnore` and then locked it with `FOR UPDATE`.
   On InnoDB the "ignored" insert takes a *shared* lock on an existing row, so two requests each held a shared lock and both then wanted an exclusive one. Every patient, bill and receipt number goes through this, so two desks working at the same instant could get an error. Fix: lock first, create only when missing.
2. **Payroll generation race** (`PayrollService::generate`): concurrent generation collided on the unique key and MySQL reported a deadlock (not a duplicate-key error), so the friendly message was never shown. Fix: generation is serialised per branch (lock on the branch row), the transaction is retried on deadlock, and a leftover deadlock is turned into the friendly message.
3. **Editing an appointment un-confirmed it** (`AppointmentService`, existed before Phase 1): MySQL returns a `TIME` column as `10:30:00` while the form sends `10:30`, so every edit looked like a move and reset the confirmation (and fired a reschedule event). Fix: times are always compared and stored as `HH:MM:SS`.
4. **Report ordering** (`DailyCollectionReport`): staff with equal totals came back in arbitrary order on MySQL. Fix: a second sort key.
Test-only fixes: hard-coded ids in `DemoDataTest` (MySQL does not rewind AUTO_INCREMENT after a rollback), a tie-order assumption in `ReportsTest`, and `ModuleScaffoldTest` no longer reboots the application (see above).

## SQLite vs MySQL: the differences that matter
- `FOR UPDATE` is a no-op on SQLite, so lock ordering, deadlocks and lost-update protection can only be verified on MySQL.
- `TIME` columns come back as `HH:MM:SS` on MySQL; SQLite returns exactly what was stored.
- `AUTO_INCREMENT` is not rewound by a rollback on MySQL; SQLite reuses ids, so tests must never assume id `1`.
- `ORDER BY` with ties has no defined order on MySQL.
- Any DDL (or a rebooted application connection) commits the open transaction on MySQL, which makes a "rolled back" test leave rows behind.
- A unique-key race can surface as deadlock (1213) instead of duplicate-key (1062).

## Still not verified
- The exact production MySQL version/configuration; multi-server deployments (rate limits and caches need a shared cache); very large data volumes; the browser screens against MySQL (the pages were rendered by the tests, not by hand); lock-wait timeouts under heavy sustained load.
