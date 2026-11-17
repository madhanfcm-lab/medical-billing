# Phase 7: GST and accounting improvements

Screen: **Insights > GST reports** (`/gst`). Permissions `gst.view` (see the screen) and `gst.export` (Excel and CSV); both admin-only by default (`database/seeders/permissions/gst.php`; grant to other roles there or via the role editor).

**Wording rule.** Everything here is an *aid for the clinic's accountant*, built from invoices saved in this software. It is **not** a GST return (not GSTR-1/3B), is not validated against the GST portal, and there is no e-invoicing, no IRN/QR and no government API. The screen says so. The app has no credit notes or refunds, so none are reported; cancelled invoices are simply excluded.

## What was added
- **HSN/SAC on services** (`services.hsn_sac`, optional, 4/6/8 digits). The code is copied onto each invoice line when the invoice is saved (`invoice_items.hsn_sac`), so a later catalogue change never alters an issued invoice. Invoices from before Phase 7 have no copy: reports then fall back to the service's current code (if any), otherwise "Not set".
- **Place of supply**: `patients.state_code` (optional, state select on the patient form, "More details") and `invoices.supply_state_code` (copied from the patient when the invoice is saved).
- **Printable invoice** (print, PDF, and the invoice page): HSN/SAC under each description, and a **Tax breakdown** table per HSN/SAC and rate (taxable value, CGST+SGST or IGST, total tax) with the place of supply.
- **GST reports** with filters: financial year (April to March), a single month of it, or a custom date range; branch (the existing branch picker rules); doctor.
- **Exports**: Excel workbook (all tables, one sheet each, real numbers and dates) and a CSV per table.

## Place of supply: how it is decided
1. Clinic state = the first two digits of the clinic GSTIN in Settings (checked against the state code list in `config/gst_states.php`). No valid GSTIN: unknown.
2. Supply state = `invoices.supply_state_code`, a snapshot of the patient's state at billing time. No patient state: unknown.
3. Both known and different: **inter-state, IGST**. Otherwise (same state, or either unknown): **intra-state, CGST + SGST**.
Existing invoices have no supply state, so they keep reporting as intra-state (their history is never rewritten). Changing a patient's state later does not alter old invoices.
This is a simple rule for B2C clinic billing. It does not model exports, SEZ, reverse charge, or a different "place of supply" by service type; confirm treatment with the accountant.

## How the split is calculated (`App\Services\GstBreakdown`)
Totals are never recalculated: `InvoiceCalculator` and stored invoice amounts are untouched. The breakdown only reads them, in integer paise:
- Each line stores tax at its rate before the bill discount; the invoice stores the discount and the scaled tax.
- The bill discount is spread over the lines in proportion to their taxable amount, and the invoice tax in proportion to line tax, by the largest-remainder method, so parts add up to the invoice's own subtotal-less-discount and tax to the paisa.
- Lines are grouped per (HSN/SAC, rate). Intra-state: CGST = floor(tax / 2), SGST = the rest (an odd paisa goes to SGST). Inter-state: IGST = tax.
- Taxable value + tax = invoice grand total, for every invoice.
- A 0% line is reported as "0% GST (exempt / nil-rated / not taxed)". The software cannot tell exempt from nil-rated or non-GST; your accountant classifies.

## Basis and scope of every report
Accrual basis, by **invoice date**. Cancelled invoices are excluded (their count is shown). Payments, collections and balances are not part of these reports (see Financial analytics). Branch and organisation scope is automatic through the model scopes. Periods are inclusive calendar days. On screen the invoice-level tables show the first 500 rows; totals and exports cover everything.

## Exactly what each export contains
All amounts in rupees with 2 decimals (CSV: plain numbers, dates as `YYYY-MM-DD`; Excel: numeric cells and real dates). Patient names are included in the invoice-level tables and are defused against spreadsheet formulas (a leading `'`). No phone, address, GSTIN of customers or payment data is exported.

| Table (CSV name) | One row per | Columns |
| --- | --- | --- |
| Monthly GST summary (`monthly`) | month of the period | Month, Invoices, Taxable value, CGST, SGST, IGST, Total tax, Invoice value; total row |
| Rate-wise summary (`rates`) | GST rate | Rate, Taxable value, CGST, SGST, IGST, Total tax; total row |
| HSN / SAC-wise summary (`hsn`) | HSN/SAC + rate | HSN/SAC ("Not set" if empty), Rate, Taxable value, CGST, SGST, IGST, Total tax; total row |
| Tax-exempt / nil-rated lines (`exempt`) | invoice + HSN/SAC with 0% GST | Invoice, Date, Patient, HSN/SAC, Value; total row |
| Invoice-wise tax breakdown (`invoices`) | non-cancelled invoice | Invoice, Date, Patient, Place of supply, Supply type, Taxable value, of which 0% GST, CGST, SGST, IGST, Total tax, Invoice total; total row |
| Tax register (`register`) | invoice + HSN/SAC + rate | Invoice, Date, Patient, Place of supply, HSN/SAC, Rate, Taxable value, CGST, SGST, IGST, Total tax; total row |

The Excel workbook (`/gst/export/excel`) has a Summary sheet (invoices, taxable value, CGST, SGST, IGST, total GST, 0% value, invoice value, cancelled count, lines without HSN/SAC) and the six tables above, using the filters on screen. CSV: `/gst/export/csv/{section}`, UTF-8 with BOM. The "Tax register" CSV is the one to hand to an accountant for import or reconciliation.

## Files
- Migration `2026_12_07_100001_add_gst_fields.php` (4 nullable columns, reversible, no data change).
- `config/gst_states.php`, `config/nav/gst.php`, `routes/modules/gst.php`, `database/seeders/permissions/gst.php`.
- Services: `GstBreakdown`, `GstPeriod`, `GstReportService`. Controller `Gst/GstReportController`, request `Gst/GstReportRequest` (extends `ReportRequest` for the branch picker). Views `gst/index`, `invoices/_tax_breakdown`.
- Routes: `gst.index`, `gst.excel`, `gst.csv`. Export reuses `App\Exports\ReportExport`.
- Edits to existing files (surgical): `InvoiceService::create` (stores `hsn_sac` and `supply_state_code`; amounts unchanged), `Service`, `Patient` (fillable), `InvoiceItem` (service relation), `ServiceRequest`, `PatientRequest`, `ServiceController` + `services/index|form`, `patients/form`, `invoices/document|show`, `InvoiceController` (eager load `items.service`).
- Tests: `tests/Feature/GstReportsTest.php`, `tests/Unit/GstBreakdownTest.php`.

## Known limits
- Reports are not GSTR forms; no B2B/B2C classification (patients have no GSTIN), no credit notes, no reverse charge, no cess, no HSN-summary quantity/UQC columns.
- The state is per patient; there is no per-invoice override on the bill form.
- HSN codes starting with 0 open in Excel as numbers (use the CSV for exact text).
- Verified on SQLite only; run the migration and open `/gst` once on MySQL.
