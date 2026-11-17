# Phase 3: Advanced Financial Analytics Dashboard

Admin-only (permission `reports.view`, which only the admin role has). Screen: **Insights > Financial analytics** at `/analytics/financial`.

## Features
- Collection windows (today, yesterday, this week, this month, this year), independent of the period filter.
- Summary cards for the chosen period: billed, collected, outstanding, unpaid on period invoices, unpaid invoices, partially paid invoices, overdue EMI, EMI collections, EMI outstanding, discounts.
- Charts (Chart.js): daily revenue, monthly revenue (last 12 months), yearly revenue (last 5 calendar years), payment methods, outstanding vs collected, branch performance, doctor performance, new vs returning patients, appointment statistics. Each shows an empty state when there is nothing to draw.
- Filters: today, yesterday, last 7 days, last 30 days, this month (default), previous month, this year, custom range (max 366 days), branch (the existing branch picker rules), doctor.
- Payment-method table, links into the detailed reports for the same period, JSON feed at `/analytics/financial/data` (same payload).
- Refunds: the app has no refund feature, so no refund figure exists (a note on the page says so).
- Reports (Reports page, Excel and PDF as usual): the existing Daily Collection (the "collection report"), Invoices, Outstanding Dues, EMI Plans, Doctor-wise Revenue, plus three new ones: **Payments**, **Branch-wise Revenue**, **Payment Methods** (registered in `config/report_modules/analytics.php`).

## Accounting basis (every metric)
All money is integer paise internally; sums come from the DB and are converted once. Periods are inclusive calendar days in `Asia/Kolkata` (`config('app.timezone')`); queries use `col >= from AND col < to+1 day`. Weeks start Monday. "Year" is the calendar year (Jan to Dec), not the Indian financial year.

| Metric | Basis | Definition |
| --- | --- | --- |
| Collected / collections / daily, monthly, yearly revenue | Cash, by `payments.payment_date` | Sum of `payments.amount`. Each receipt is counted once. Includes receipts on invoices that were later cancelled (the money was received; same as the existing Daily Collection report). |
| EMI collections | Cash | Payments of type `emi` in the period (instalments and down payments), counted once. Never added to `invoice.paid_amount`. |
| Invoice payments | Cash | Payments of type `invoice`. Collected = invoice payments + EMI payments. |
| Payment method breakdown | Cash | Collected grouped by `payments.mode`. |
| Billed | Accrual, by `invoice_date` | Sum of `grand_total` of non-cancelled invoices. Stand-alone EMI plans are not invoices and are not billed. |
| Discounts | Accrual | Sum of bill-level `discount_amount` on non-cancelled invoices in the period (as in the existing reports). Line-item discounts are shown separately in the hint; they are already deducted in the billed amounts. |
| Unpaid / partially paid invoices | Snapshot of invoices dated in the period | Non-cancelled invoices with status `unpaid` / `partially_paid`: count and balance as of now. |
| Unpaid on period invoices, Outstanding vs collected chart | Invoices dated in the period | `balance_amount` vs `paid_amount` as of now (paid + balance = billed). |
| Outstanding now | Snapshot as of today (not period based) | Balances of non-cancelled invoices + balances of open (active/defaulted) stand-alone EMI plans. A plan tied to an invoice is already inside the invoice balance, so it is never added again (same rule as the main dashboard and Outstanding Dues). |
| EMI outstanding | Snapshot | Balance of every open plan. A subset view: the invoice-linked part is already in Outstanding, do not add the two. |
| Overdue EMI | Snapshot | Unpaid instalments past their due date on open plans (`EmiInstallment::overdue()`). Invoices carry no due date, so an unpaid invoice is "outstanding", never "overdue". |
| Branch performance | Billed by invoice date, collected by receipt date | per `branch_id`. |
| Doctor performance and the doctor figures | Invoice basis | Billed and paid-so-far (`paid_amount`) on the doctor's invoices dated in the period, like Doctor-wise Revenue. Note this "paid so far" can differ from the cash "collected" figure for the same period. |
| New vs returning | Activity | Distinct patients with a visit in the period; "new" = no earlier visit (in the branch scope shown). |
| Appointments | Activity | Count by status, by `appointment_date`. |

Doctor filter: payments have no doctor of their own, so a doctor's payments are those against that doctor's invoices; stand-alone EMI plans (no doctor) are left out, and the page says so.
Branch/organisation scope: all queries go through the models' global scopes, so a clinic never sees another's data and the admin sees the branch they are working in (or "all branches").

## One owner per number
`App\Services\FinancialMetrics` owns every figure. Also delegating to it (surgical edits, same results): `DashboardService` (today/month collection, total outstanding), `DailyCollectionReport` (total), `DoctorRevenueReport` (invoice aggregates), and the three new reports. `FinancialAnalyticsService` only assembles cards and charts; it does no money arithmetic of its own.

## Extension seam for Phase 6 (expenses / P&L)
Implement `App\Contracts\AnalyticsContributor` and list the class in `config/analytics_modules/<module>.php` (returns a list of class names; `.gitkeep` keeps the folder). The dashboard then shows a section after the core ones with no change to it:

```php
class ExpensesContributor implements AnalyticsContributor {
    public function key(): string { return 'expenses'; }
    public function title(): string { return 'Expenses & profit'; }
    public function permission(): ?string { return 'expenses.view'; }   // null = reports.view only
    public function cards(ReportFilters $f): array {
        $collected = app(FinancialMetrics::class)->collected($f);          // reuse, never recompute
        $spend = /* expense total for $f->from..$f->to, $f->doctorId ignored if n/a */ 0;
        return [AnalyticsCard::money('profit', 'Net profit', $collected - $spend, 'success')];
    }
    public function charts(ReportFilters $f): array {
        return [new AnalyticsChart('expense_by_month', 'Expenses', 'bar', $labels, [['label' => 'Expenses', 'data' => $paise]])];
    }
}
```
Rules: money values are integer paise (`AnalyticsCard::money`, `AnalyticsChart` with `money: true`); chart `color` is a hex string (or a list of hex strings for doughnut/bar points); chart `type` is `line|bar|doughnut`; chart keys must be unique on the page. `ReportFilters` carries `from`, `to` (inclusive) and `doctorId`; branch/org scope is automatic via model scopes. A contributor whose `permission()` the user lacks is skipped. Sections also appear in the JSON feed. `AnalyticsRegistry::register()` adds one at runtime (tests/providers). Profit should be `FinancialMetrics::collected()` (cash) minus expenses on the same period; if accrual profit is wanted, add a method to `FinancialMetrics` rather than a second query elsewhere. Drop-in reports for expenses go in `config/report_modules/`.

## Files
- Backend: `app/Services/FinancialMetrics.php`, `app/Services/FinancialAnalyticsService.php`, `app/Analytics/{AnalyticsPeriod,AnalyticsCard,AnalyticsChart,AnalyticsRegistry}.php`, `app/Contracts/AnalyticsContributor.php`, `app/Http/Controllers/Analytics/FinancialDashboardController.php`, `app/Http/Requests/Analytics/AnalyticsFilterRequest.php` (extends `ReportRequest` for permission and the branch picker), reports `app/Reports/{PaymentReport,BranchRevenueReport,PaymentMethodReport}.php`.
- Routes (`routes/modules/analytics.php`): `GET analytics/financial` (`analytics.financial`), `GET analytics/financial/data` (`analytics.financial.data`); middleware: staff stack + `permission:reports.view`.
- Views/assets: `resources/views/analytics/{financial,_chart}.blade.php`, `public/js/modules/analytics.js`, `public/css/modules/analytics.css`, menu `config/nav/analytics.php`.
- No new permission, table or model. Migration `2026_12_03_100001_add_analytics_indexes.php` adds only indexes (payments branch+date, payments invoice, invoices branch+date, invoices doctor+date, emi_plans status+invoice, visits patient+date, visits branch+date); guarded by `Schema::hasIndex`, reversible.
- Tests: `tests/Feature/AnalyticsDashboardTest.php`.

## Known limits
- Daily chart is capped by the 366-day custom range limit.
- Item-level discount is not part of the headline Discounts figure.
- "New" patients are relative to visits in the branch scope in view.
- Verified on SQLite only; the date comparisons and aggregates are plain Eloquent, but run the migration and open the page once on MySQL.
