# Phase 8: Payroll and Employee Salary Management

Turns the manual salary entries into a structured payroll: salary structures, monthly payroll runs generated from attendance,
review, approval, explicit payment, payslips (print and PDF) and reports. Built on the existing `employees`, `attendances`
and `salary_payments`; there is **no second payment ledger**.

## Workflow

```
generate -> DRAFT -> REVIEWED -> APPROVED -> PAID (per entry; run is PAID when every live entry is settled)
                \         \          \
                 +---------+----------+--> REVERSED (explicit, with a reason)
```

| State | Meaning | What can still change |
| --- | --- | --- |
| draft | just generated | refresh from attendance, add/remove one-off adjustments, review, discard |
| reviewed | checked | reopen to draft, approve, discard |
| approved | frozen | only **pay** an entry, or **reverse** (approval right) |
| paid | an entry whose `salary_payments` row exists | nothing |
| reversed | kept for history, no longer counts | nothing; the employee and month can be generated again |

* **Generating or approving never marks anything as paid.** Paying is a separate action (`payroll.pay`) that creates the
  `salary_payments` row (the same table the old Salary screen and the Salary report use) and links it to the entry. If a
  salary payment for the same employee and month already exists, the payer must tick a confirmation first.
* **Immutability.** `PayrollEntry` and `PayrollEntryLine` enforce it themselves: once an entry is approved/paid/reversed the
  model throws a `LogicException` for any change except the two legal moves out of "approved" (to paid, or to reversed), and
  entries are never deleted. No route or stray update can rewrite approved figures.
* **Reversal.** Needs a reason (kept in the audit trail). Approved payroll is reversed with `payroll.approve`; draft/reviewed
  with `payroll.manage`. A run can be reversed as a whole only while nothing in it is paid; unpaid entries of a part-paid run can be
  reversed one by one. A **paid** entry cannot be reversed in this module (delete/correct the money through accounting
  practice outside the app; the linked `salary_payments` row is also protected from edit/delete in the old Salary screen).
* A reversed entry sets `active_key = NULL`, so the same employee and month can be generated again; the old entry stays.

## Calculation rules (attendance proration)

Implemented in `App\Services\PayrollCalculator` (pure maths, nothing saved). Configurable in `config/payroll.php` (env `PAYROLL_LEAVE_IS_PAID`, `PAYROLL_UNMARKED_DAYS_PAID`).

* The salary month is its **calendar days** (there is no weekly-off or holiday calendar in the app).
* Days before the **joining date** are not payable.
* `present` = 1 day, `half_day` = loses half a day, `leave` = **paid** (config), `absent` = unpaid, **no record = paid** (config)
  (only recorded absences reduce pay; the payslip page warns about days with no record so the reviewer can fix attendance and refresh).
* `payable days / month days` is the proration factor. All money is integer paise, rounded half up.
* **Basic** is prorated. **Fixed** components are prorated only if their "prorate" flag is set. **Percentage** components are a percentage of the
  *earned* (prorated) basic. Net = earned basic + earnings - deductions. A negative net blocks approval; zero net is allowed (nothing to pay).
* **No statutory deduction (PF, ESI, TDS, professional tax...) is assumed or computed.** Only components the clinic enters in the structure exist.
* The attendance, structure values and results are **snapshotted** into the entry, so later edits of attendance or structure never change a payslip.

## Salary structures

Dated versions per employee (`effective_from`). Payroll for a month uses the latest version starting on or before the end of that month.
Components: name, earning/deduction, fixed amount or % of basic, prorate flag. A version that payroll already used is never edited:
a new start date is required (the same-date unused version is replaced). Changes to components are written to the audit log
(`components changed`, with before/after).

## Who can see what

| Permission | Allows |
| --- | --- |
| `payroll.view` | see structures, runs, entries, **any** payslip, payroll reports |
| `payroll.manage` | edit structures, generate, adjust, refresh, review/reopen, discard draft/reviewed payroll |
| `payroll.approve` | approve; reverse approved payroll |
| `payroll.pay` | record the payment of an approved entry |
| `payroll.self` | an employee reads **only their own** approved/paid payslips (`/payroll/my-payslips`) |

Admin gets all. Receptionist and doctor roles get only `payroll.self`. **Decision (employee self-service):** a login sees a payslip only if
it has `payroll.self`, its user is the one linked to the employee record (`employees.user_id`), and the payroll is approved or paid (never drafts).
`PayrollEntryPolicy@view` enforces this for the payslip HTML and PDF. Rights are independent (a manager cannot approve, an approver cannot generate, nobody
pays without `payroll.pay`). `payroll.manage` and the others are meant to be given together with `payroll.view`.
Payslip pages send `Cache-Control: private, no-store`. Payroll reports additionally need `payroll.view` on top of `reports.view`.

## Tables (migrations `2026_12_08_100001`, `100002`)

* `payroll_structures` (org, branch, employee, effective_from, basic_salary, notes; unique employee+effective_from) and `payroll_structure_lines`.
* `payroll_runs` (org, branch, period_month, status, totals, reviewer/approver/reversal fields).
* `payroll_entries` (one employee-month: attendance snapshot, money snapshot, status, `salary_payment_id` -> `salary_payments`, reversal fields).
  **Unique `(employee_id, period_month, active_key)`** with `active_key = 1` while live and NULL once reversed: the database itself blocks duplicates; the service
  also skips employees that already have a live entry and catches the unique violation.
* `payroll_entry_lines` (snapshot lines: structure or one-off adjustment).

All additive; `salary_payments` is unchanged. No destructive change.

## Code

Models `PayrollStructure(+Line)`, `PayrollRun`, `PayrollEntry(+Line)` (tenant/branch scoped via `BelongsToBranch`, `TracksUser`; structure/run/entry are `Auditable`
with events `reviewed`, `approved`, `paid`, `reversed`); enums `PayrollStatus`, `PayrollComponentKind`, `PayrollCalcType`; services `PayrollCalculator`, `PayrollStructureService`,
`PayrollService` (all workflow in transactions with `lockForUpdate`); policy `PayrollEntryPolicy`; controllers in `App\Http\Controllers\Payroll`; form requests in `App\Http\Requests\Payroll`.

## Routes (`routes/modules/payroll.php`, names `payroll.*`)

`/payroll` (runs list), `/payroll/runs/create|{run}`, POST `runs`, `runs/{run}/review|reopen|approve|reverse`, `/payroll/entries/{entry}` (+ `refresh`, `adjustments`, `pay`, `reverse`),
`/payroll/structures`, `/payroll/structures/{employee}` (GET/PUT), `/payroll/payslips/{entry}` and `/pdf`, `/payroll/my-payslips`.

## Reports (`config/report_modules/payroll.php`)

"Payroll: Employee-wise" and "Payroll: Branch-wise" (salary months overlapping the period; default = approved and paid payroll; status filter incl. "every status"). Screen, Excel, PDF.
The branch report follows the branch switcher: "All branches" shows every branch grouped.

## Shared files edited (all small)

* `app/Reports/AbstractReport.php` + `app/Http/Controllers/ReportController.php`: optional `permission()` on a report so sensitive reports are hidden and 403 without it.
* `app/Services/ActivityLogger.php`: `write()` made public (used to log structure component changes).
* `app/Models/Employee.php`: `payrollStructures()` relation. `app/Models/SalaryPayment.php`: `payrollEntry()` relation.
* `app/Http/Controllers/SalaryPaymentController.php`: edit/update/delete refuse a payment created from payroll.
* `resources/views/employees/show.blade.php`: "Salary structure" button (needs `payroll.view`).

## Setup

`php artisan migrate` then `php artisan db:seed --class=RolesAndPermissionsSeeder` (adds the five permissions). Give `payroll.view/manage/approve/pay` to non-admin roles as needed
(admin has them automatically). Link each login to its employee record (Employees screen) so staff can open their own payslips.

## Known limits

* One run per branch and month at a time is not enforced (a second run only adds employees that were missing); per-employee duplicates are impossible.
* Generation needs one branch selected (not "All branches").
* Paid salary cannot be reversed inside the module; there is no arrears/adjustment carry-forward to a later month (use a one-off adjustment in the next draft).
* Weekly offs, public holidays, overtime, loans and leave balances do not exist in the app, so they are not modelled.
* No automatic emailing/WhatsApp of payslips.
