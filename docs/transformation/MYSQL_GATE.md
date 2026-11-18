# MySQL gate (wave A + B, branch feature/phase-1-appointment-calendar, HEAD 2076efe)

Method: `docs/mysql-validation.md`. Everything ran on throwaway databases `zz_clinic_gate_<timestamp>_<tag>` (utf8mb4 / utf8mb4_unicode_ci) created and dropped by `scripts/mysql-gate/`.
The application database, `aureuserp`, `vbedu*` and every other database were never connected to; `.env` was not changed (the connection is passed as process environment variables
and `phpunit-mysql-gate.xml`); `SELECT DATABASE()` was printed before and after every phase and always showed the throwaway name.
Server: MySQL 26.7.0 (Homebrew), InnoDB, REPEATABLE-READ. Repeat on the production MySQL version.

## Tooling
| File | Purpose |
| --- | --- |
| `scripts/mysql-gate/lib.sh` | safety helpers: name must match `^zz_clinic_gate_[0-9]{14}(_[a-z0-9]+)?$`; `DROP DATABASE` only for a name this tooling created (registry file) and that still exists with exactly that name; password read from `.env` into the child environment only, never printed |
| `scripts/mysql-gate/gate.sh` | `create [tag]`, `migrate <db> [--seed]`, `artisan <db> ...`, `php <db> file`, `phpunit <db> ...`, `drop <db>`, `list`, `fresh-run <cmd>` (create, migrate, seed, run, always drop) |
| `scripts/mysql-gate/pre-programme-migrate.sh <db> [commit]` | migrates to the pre-programme schema: the migrations of commit `bdc8377` extracted with `git archive` into a temp dir, applied with `--realpath --path` (the 54 files are byte-identical to today's non-2027 files) |
| `scripts/mysql-gate/upgrade-fixture.sql`, `row-counts.sh` | the upgrade fixture and an exact per-table `COUNT(*)` snapshot |
| `scripts/mysql-gate/concurrency.sh` + `concurrency/{boot,run,worker}.php` | parallel-process checks (workers boot first, then spin until one shared release instant) |
| `phpunit-mysql-gate.xml` + `scripts/mysql-gate/bootstrap.php` | copy of `phpunit.xml` with `DB_CONNECTION=mysql` forced; the database name comes only from the process environment (default is a sentinel that does not exist) and the bootstrap aborts unless it is a `zz_clinic_gate_*` database |

Commands used (the other agent runs the full suite the same way):
```
scripts/mysql-gate/gate.sh create fresh                  # prints zz_clinic_gate_<ts>_fresh
scripts/mysql-gate/gate.sh migrate <db> --seed           # migrate + RolesAndPermissionsSeeder
scripts/mysql-gate/gate.sh phpunit <db>                  # full suite on MySQL: uses phpunit-mysql-gate.xml
scripts/mysql-gate/gate.sh drop <db>
```

## 1. Fresh install (`migrate` + `RolesAndPermissionsSeeder`)
All 63 migrations applied in one batch, no error. 88 base tables, all InnoDB; one table collation and one column collation (`utf8mb4_unicode_ci`), no mixed collations; 297 foreign keys in total;
57 permissions; `organization_specialties` empty, the one organization "My Clinic" is `unconfigured`; no `locale` column anywhere.
New tables: `organization_specialties`, `visit_consultations`, `therapy_plans`, `therapy_sessions`, `inventory_purchase_returns`, `inventory_purchase_return_items` (their FKs: 8 restrict/cascade/set-null mixes, e.g. consultation->visit cascade, links to doctor/user set null; return items->return cascade, ->purchase item restrict).
Unique keys present: `visit_consultations(visit_id,specialty)`, `organization_specialties(organization_id,specialty)`, `therapy_sessions(therapy_plan_id,session_no)`, `inventory_purchase_returns(organization_id,return_number)`, `inventory_movements(reversal_of_id)`.
Default expense categories on a fresh DB: 9 rows, with "Clinical supplies (not tracked in stock)".

## 2. Upgrade path
Pre-programme schema (54 migrations from `bdc8377`) + fixture, then `migrate` (the 9 `2027_*` files, batch 2).
Fixture, DB "a" (three organizations): org 1 (non-dental, 3 patients, 2 invoices totalling 1,250.50, doctor "Physician", 1 expense in "Dental materials", `site_theme` accent `#0E4D55` and a `site_theme_history` row, users with locales `ta`, `NULL`, a patient account with `ta`);
org 2 (dental: patient + `dental_finding`, `site_theme` with the invalid accent `red`, default category "Dental materials"); org 3 ("My Clinic", untouched content, plus an own non-default category named "Dental materials").
DB "b": the pristine single organization.

| Assertion | Result |
| --- | --- |
| 9 migrations applied, 54 -> 63 | pass |
| `users.locale` and `patient_accounts.locale` gone | pass |
| `brand_accent` copied: org 1 `#0E4D55` (exact), org 2 falls back to default `#C9952B` (invalid `red`); old `site_theme` / `site_theme_history` rows kept (settings 3 -> 5, only the 2 new rows) | pass |
| Backfill (PLAN 5.1): org 2 dental -> `dental` enabled, `confirmed`, source `backfill_usage`; org 1 (patients/invoices, "Physician") -> primary `general_medicine`, `general_medicine` AND `dental` enabled, `pending_review`, source `backfill_unreviewed` | pass |
| Pristine placeholder (DB "b", only organization, nothing in any evidence table) -> `setup_state=placeholder`, `unconfigured`, primary NULL, no specialty rows | pass |
| Default category renamed only where untouched: orgs 1 and 2 -> "Clinical supplies (not tracked in stock)" (expense 1 still points at the same category id); org 3's own non-default "Dental materials" untouched | pass |
| Row counts of every pre-existing table identical before/after (only the 6 new empty tables, +9 migrations, +2 settings, +5 specialty rows differ); invoice total unchanged | pass |
| Re-running `migrate` after rollback gives the same result (states, accents, 5 specialty rows) | pass |

Observations (no defect, but state them):
- In DB "a", org 3 (a "My Clinic" with untouched content) is `configured` / `pending_review` and NOT `unconfigured`, because PLAN 4 rule 1 requires it to be the **only** organization. This is by design; the placeholder branch is only reachable on a single-organization install (DB "b").
- The backfill writes no specialty rows for the placeholder (PLAN 5.1 mentions a source `backfill_untouched`; the code enables nothing, so that source is never written). Documentation difference only.
- The old seed migration `2026_12_06_100002` takes the category names from `ExpenseCategoryService`, so a pre-programme database built from today's code already has "Clinical supplies (not tracked in stock)"; the fixture put the old label back with SQL to simulate a real pre-programme database.

### Rollback (`migrate:rollback`, batch 2) and re-migrate
All 9 `down()` ran without error. Result, exactly the limits stated in PLAN 9b:
- `users.locale` and `patient_accounts.locale` are back and **all NULL** (the original `ta` / `hi` / `ta` values are not recovered).
- `brand_accent` rows removed; the old `site_theme` rows still there (3 rows, as before the upgrade).
- `organization_specialties`, `primary_specialty`, `specialty_state`, `setup_state`, `return_id`, `reversal_of_id` (and the other new movement columns) and the 5 new tables are gone: the specialty choices made by the backfill disappear.
- Expense categories renamed back to "Dental materials" (orgs 1 and 2); org 3's own category untouched.
- Row counts of all pre-existing tables identical to the pre-upgrade snapshot (same 12 non-empty tables); `migrations` back to 54. Re-migrate: 9 applied again, backfill repeated identically.
So: schema reversible, locale data not (as documented), rollback after real use of the new tables loses their content.

## 3. Real parallel-process checks (fresh DB, workers released at the same instant)
`scripts/mysql-gate/concurrency.sh <db> <rounds> [scenario]`. Each round seeds new data and asserts: stock quantity and value equal the ledger sums, lots equal stock, `balance_after` replays correctly, stock never negative, no duplicate rows/numbers.
Rounds run: (i) 16, (ii) 6, (iii) 16, (iv) 16, (v) 16.

| Scenario | Outcome per round | Integrity |
| --- | --- | --- |
| (i) 6 concurrent returns of 4 pcs from a purchase line of 10 | every round: 2 succeeded (8 returned, stock 2), 4 refused cleanly ("Only 2 pcs ... can still be returned"); 0 errors, 0 deadlocks | clean in 16/16 |
| (ii) 6 concurrent reversals of ONE usage row | every round: exactly 1 reversal row and stock back to 20; **but 5 of 6 workers crashed with MySQL error 1062 instead of being refused cleanly: DEFECT D1** | data clean in 6/6 (exactly one reversal row); behaviour defective in 6/6 |
| (iii) 3 returns + 3 usages of 4 pcs against 10 pcs | every round: exactly 2 operations succeeded (1 return + 1 usage in every round observed), stock 2, 4 refused cleanly; 0 errors | clean in 16/16 (stock never negative, value equals ledger) |
| (iv) 8 concurrent saves/finalisations of one visit consultation (4 final, 4 draft, with a follow-up date) | 1-3 succeeded (drafts that ran before the finalisation, then the finalisation), the rest refused with "This consultation is final"; 1 `visit_consultations` row, 1 follow-up, status final; 0 errors | clean in 16/16 |
| (v) 6 concurrent usages of 3 pcs from 10 | every round: 3 succeeded, 3 refused ("Not enough ..."), stock 1; **no 1213 deadlock and no lock timeout in any round** | clean in 16/16 |

Over all rounds: no MySQL 1213 (deadlock) and no 1205 (lock wait timeout) occurred anywhere. Final cross-check on the fresh DB after all runs: 70 usages, 6 reversals, 48 return documents, 16 consultations, and **0** `inventory_stocks` rows whose quantity/value differ from their ledger sums.

### D1 (defect, for the implementation agent): concurrent reversal of one usage row crashes with a unique-key error
- File/line: `app/Services/InventoryStockService.php`, `reverseUsage()`, the "already reversed" check at line 132 (`InventoryMovement::withoutGlobalScopes()->where('reversal_of_id', $original->id)->exists()`), after `lockStock()` at line 129; the exception surfaces from `post()` line 327 (`InventoryMovement::create`) via `applyIn()` line 136.
- Scenario: 6 processes call `reverseUsage()` on the same usage movement at the same instant. One wins; the 5 others fail with `Illuminate\Database\UniqueConstraintViolationException` SQLSTATE 23000 / 1062 `Duplicate entry '<id>' for key 'inventory_movements.inventory_movements_reversal_of_id_unique'` instead of the friendly "This usage has already been reversed" validation error (in the web layer that is an HTTP 500 for the second person who clicks).
- Cause (proven): InnoDB REPEATABLE-READ. `InventoryMovement::...->find($usage->id)` (line ~116) is a plain read and fixes the transaction's snapshot BEFORE the stock row is locked. `lockStock()` is a locking read, so it waits for the winner and sees its committed data, but the following `->exists()` is a plain consistent read and still uses the old snapshot, so it does not see the winner's reversal row and the insert then hits the UNIQUE backstop. Demonstrated separately on a scratch table: snapshot read after the lock returned 0 rows, the same query with `FOR UPDATE` returned 1.
- Evidence: stack `InventoryStockService.php:327 <- :178 post <- :136 applyIn <- :115 transaction`, reproduced in 6 of 6 rounds, always 5 errors + 1 success. Data integrity holds (the unique key does its job: exactly one reversal row, stock correct), so it is an error-handling defect, not corruption.
- Suggested fix (either one): make the check a locking read: `->where('reversal_of_id', $original->id)->lockForUpdate()->exists()`; and/or take the stock lock before reading the original (read the movement's item/branch with a non-snapshot read first), and as a backstop catch `UniqueConstraintViolationException` for `reversal_of_id` and turn it into the same validation message. Re-run `scripts/mysql-gate/concurrency.sh <db> 5 ii` afterwards; expected: ok=1, refused=5, error=0.
- Note: `InventoryPurchaseReturnService::create` is not affected (it takes its locking reads before any plain read, and scenarios i and iii were clean).

## 4. Final state
All databases created by the gate were dropped; `scripts/mysql-gate/gate.sh list` (`SHOW DATABASES LIKE 'zz\_clinic\_gate\_%'`) returns no rows. The phpunit path was also smoke-tested (`InventoryReturnsAccessTest`, 11 tests green on a throwaway DB, dropped afterwards); the full suite was not run.
