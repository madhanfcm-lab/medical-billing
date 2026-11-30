# Product screenshots

Genuine captures of the running application (Chrome headless, 1440x900 viewport, light theme, 2x then downscaled to 1600x1000 WebP q82), taken against a throwaway database filled with fictional demo data ("Meridian Family Clinic", invented people, 0000 555 phone numbers, example.com addresses). No real data. All files are 1600x1000 px (16:10).

| File | Screen | Status |
|---|---|---|
| dashboard.webp | Dashboard: quick actions, today's collection, outstanding, attention items, today's patients | Real working module |
| calendar.webp | Appointment calendar, week view, ~35 bookings, booking requests panel | Real working module |
| patients.webp | Patient list (UHID, age, phone) | Real working module |
| patient-detail.webp | Patient profile: balance, medical alert, summary tiles, timeline | Real working module |
| doctors.webp | Doctors list (specialisation, department, fee) | Real working, plain list (no doctor photos or cards) |
| billing.webp | Bills list with paid / unpaid status and balances | Real working module |
| invoice.webp | A single bill: items, GST breakdown, payments, totals, audit trail | Real working module |
| inventory.webp | Inventory items with stock levels and "Low" flags | Real working module |
| attendance.webp | Daily attendance sheet with summary counts | Real working module |
| payroll.webp | Payroll run (October 2026, approved) with per-employee gross, deductions, net | Real working module |
| reports.webp | Daily Collection report with KPIs and per-day breakdown by payment mode | Real working module |
| analytics.webp | Financial analytics (KPI cards; charts further down the page were not in the first screen) | Real working module |
| branches.webp | Branch list (2 branches) with the branch switcher in the top bar | Real; the switcher dropdown could not be captured open |
| portal.webp | Patient portal home (amount due, next appointment, follow-up, recent visits and bills) | Works, but the portal's top navigation links (Visits, Bills, Password) render as near-invisible dark-on-navy text in light mode. Product defect; consider cropping the header or fixing before using. |

Notes: the PNG-to-WebP pipeline used q82; every file is far below 220 KB.

## Added 2026-11-30 (outpatient screens)

Captured the same way (Chrome headless, 1440x900 at 2x, downscaled to 1600x1000 WebP q82) against a separate throwaway database holding one fictional patient's full outpatient journey ("Meridian Family Clinic", Asha Verma, Dr. Rao). No real data.

| File | Screen | Status |
|---|---|---|
| consultation.webp | General medicine consultation (finalised): allergy banner, vitals, complaint, diagnosis, side panel | Real working module |
| prescription.webp | Patient record, Prescriptions tab: a finalised three-medicine prescription with Print and Pharmacy actions | Real working module |
| pharmacy.webp | Pharmacy: the queue of prescriptions to dispense | Real working module |
| investigations.webp | A patient's investigation history: a resulted test, flag, billed invoice | Real working module |
| queue.webp | Waiting queue | Real working module |
