# Phase 10A: Mobile responsiveness

Module `mobile`. Files: `public/css/modules/mobile.css`, `public/js/modules/mobile.js` (both auto-loaded on every staff page), `tests/Feature/MobileAssetsTest.php`. No Blade view, route, API, lang or PHP file was changed; no behaviour or text changed.

## What changed

All CSS is inside width media queries (below 992px: phones and tablets; below 576px: phones), so desktop rendering is untouched.

* **Top bar**: wraps to two rows when it cannot fit (buttons first, search on its own full-width row on phones); date, user name and language name are hidden below 992px (icons stay); long branch names are ellipsised. This removed the 768px page-level overflow that every page had (the right-hand button group ended at about 791px).
* **Touch targets**: buttons (also `btn-sm`/icon buttons), pagination links, dropdown items, form controls, select2 boxes, FullCalendar buttons, tabs, `summary` toggles, modal close buttons, sidebar links are at least 44px tall and wide; checkboxes and switches are larger.
* **Tables / DataTables**: scroll horizontally inside their card; the search and length boxes go full width, info and pagination centre and wrap.
* **Forms**: 16px fields on phones (stops iOS zooming on focus), input groups wrap, stat tiles and dashboard quick tiles shrink and stack, long Tamil/Hindi labels wrap (`overflow-wrap`), payroll step bar shrinks.
* **Modals / dropdowns / SweetAlert / toasts**: nearly full width on phones, body scrolls inside the screen height (`dvh`), footers wrap, dropdown menus never wider than the screen.
* **mobile.js**: (1) locks page scrolling behind the open menu drawer; (2) adds `inputmode`/`autocomplete` hints (tel, email, numeric, decimal) to text and number inputs that do not already set them, including rows added later. It never changes values, names or types.

## Method and evidence

Headless Chrome against a throwaway SQLite database (demo seed plus a few hand-inserted inventory, expense, dental-plan and payroll rows so that lists are not empty). Each page was loaded as admin inside an iframe 390px (and 768px) wide, after 2.5s for DataTables/Chart.js/FullCalendar; measured: `documentElement.scrollWidth > innerWidth` (page-level overflow, elements inside a scrolling container are ignored) and the number of visible tap targets (buttons, links styled as buttons, inputs, selects, select2, pagination, dropdown items) smaller than 44px in either direction. States measured: sidebar open, top-bar "New" menu open, and the patient "Receive payment" dialog. Tamil and Hindi were measured by setting the admin user's locale (Tamil at 390 and 768, Hindi at 390 only).

Cell format: `OVF <scrollWidth>` or `ok`, then `/ <number of undersized tap targets>`.

Summary (52 page states; en and ta at 2 widths = 104 measurements, hi at 390 = 52):

| Locale | Overflowing before | Overflowing after | Undersized taps before | after |
|---|---|---|---|---|
| English | 56 of 104 | 0 | 1765 of 2131 | 18 of 2094 |
| Tamil | 58 of 104 | 0 | 1677 of 2046 | 18 of 2039 |
| Hindi (390) | 4 of 52 | 0 | 808 of 971 | 17 of 955 |

Full table:

| Page | Width | EN before (overflow / taps<44) | EN after | Tamil before | Tamil after | Hindi before | Hindi after |
|---|---|---|---|---|---|---|---|
| dashboard | 390 | OVF 396 / 9 | ok / 0 | OVF 464 / 7 | ok / 0 | OVF 396 / 7 | ok / 0 |
| dashboard | 768 | OVF 791 / 9 | ok / 0 | OVF 826 / 7 | ok / 0 | n/a | n/a |
| dashboard + sidebar open | 390 | OVF 396 / 9 | ok / 0 | OVF 464 / 7 | ok / 0 | OVF 396 / 7 | ok / 0 |
| dashboard + sidebar open | 768 | OVF 791 / 9 | ok / 0 | OVF 826 / 7 | ok / 0 | n/a | n/a |
| top bar create menu | 390 | OVF 396 / 16 | ok / 0 | OVF 464 / 14 | ok / 0 | OVF 396 / 14 | ok / 0 |
| top bar create menu | 768 | OVF 791 / 16 | ok / 0 | OVF 826 / 14 | ok / 0 | n/a | n/a |
| patients list | 390 | ok / 14 | ok / 0 | ok / 14 | ok / 0 | ok / 14 | ok / 0 |
| patients list | 768 | OVF 791 / 34 | ok / 0 | OVF 826 / 34 | ok / 0 | n/a | n/a |
| patient create form | 390 | ok / 12 | ok / 0 | ok / 12 | ok / 0 | ok / 12 | ok / 0 |
| patient create form | 768 | OVF 791 / 15 | ok / 0 | OVF 826 / 15 | ok / 0 | n/a | n/a |
| patient page | 390 | ok / 9 | ok / 0 | ok / 8 | ok / 0 | ok / 9 | ok / 0 |
| patient page | 768 | OVF 791 / 9 | ok / 0 | OVF 826 / 9 | ok / 0 | n/a | n/a |
| patient receive dialog | 390 | ok / 16 | ok / 0 | ok / 14 | ok / 0 | ok / 16 | ok / 0 |
| patient receive dialog | 768 | OVF 791 / 16 | ok / 0 | OVF 826 / 16 | ok / 0 | n/a | n/a |
| appointments list | 390 | ok / 22 | ok / 0 | ok / 22 | ok / 0 | ok / 22 | ok / 0 |
| appointments list | 768 | OVF 791 / 27 | ok / 0 | OVF 826 / 24 | ok / 0 | n/a | n/a |
| appointment calendar | 390 | ok / 24 | ok / 0 | ok / 24 | ok / 0 | ok / 24 | ok / 0 |
| appointment calendar | 768 | OVF 791 / 24 | ok / 0 | OVF 826 / 24 | ok / 0 | n/a | n/a |
| appointment show | 390 | ok / 12 | ok / 0 | ok / 12 | ok / 0 | ok / 12 | ok / 0 |
| appointment show | 768 | OVF 791 / 12 | ok / 0 | OVF 826 / 12 | ok / 0 | n/a | n/a |
| appointment create | 390 | ok / 16 | ok / 0 | ok / 14 | ok / 0 | ok / 16 | ok / 0 |
| appointment create | 768 | OVF 791 / 16 | ok / 0 | OVF 826 / 16 | ok / 0 | n/a | n/a |
| invoices list | 390 | ok / 18 | ok / 0 | ok / 18 | ok / 0 | ok / 18 | ok / 0 |
| invoices list | 768 | OVF 791 / 38 | ok / 0 | OVF 826 / 18 | ok / 0 | n/a | n/a |
| new bill form | 390 | ok / 18 | ok / 1 | OVF 421 / 18 | ok / 1 | ok / 18 | ok / 1 |
| new bill form | 768 | OVF 791 / 19 | ok / 1 | OVF 826 / 19 | ok / 1 | n/a | n/a |
| invoice show | 390 | ok / 11 | ok / 0 | ok / 11 | ok / 0 | ok / 11 | ok / 0 |
| invoice show | 768 | OVF 791 / 11 | ok / 0 | OVF 826 / 11 | ok / 0 | n/a | n/a |
| payments | 390 | ok / 17 | ok / 0 | ok / 17 | ok / 0 | ok / 17 | ok / 0 |
| payments | 768 | OVF 791 / 27 | ok / 0 | OVF 826 / 27 | ok / 0 | n/a | n/a |
| visits list | 390 | ok / 18 | ok / 0 | ok / 18 | ok / 0 | ok / 18 | ok / 0 |
| visits list | 768 | OVF 791 / 28 | ok / 0 | OVF 826 / 28 | ok / 0 | n/a | n/a |
| visit show | 390 | ok / 11 | ok / 0 | ok / 11 | ok / 0 | ok / 11 | ok / 0 |
| visit show | 768 | OVF 791 / 11 | ok / 0 | OVF 826 / 11 | ok / 0 | n/a | n/a |
| reports | 390 | ok / 7 | ok / 0 | ok / 7 | ok / 0 | ok / 7 | ok / 0 |
| reports | 768 | OVF 791 / 7 | ok / 0 | OVF 826 / 7 | ok / 0 | n/a | n/a |
| dental chart | 390 | ok / 25 | ok / 16 | ok / 25 | ok / 16 | ok / 25 | ok / 16 |
| dental chart | 768 | OVF 797 / 9 | ok / 0 | OVF 826 / 9 | ok / 0 | n/a | n/a |
| dental plan | 390 | ok / 19 | ok / 0 | ok / 14 | ok / 0 | ok / 19 | ok / 0 |
| dental plan | 768 | OVF 797 / 21 | ok / 0 | OVF 826 / 19 | ok / 0 | n/a | n/a |
| dental plans list | 390 | ok / 15 | ok / 0 | ok / 15 | ok / 0 | ok / 15 | ok / 0 |
| dental plans list | 768 | OVF 797 / 16 | ok / 0 | OVF 826 / 15 | ok / 0 | n/a | n/a |
| dental plan create | 390 | ok / 22 | ok / 0 | ok / 21 | ok / 0 | ok / 22 | ok / 0 |
| dental plan create | 768 | OVF 797 / 22 | ok / 0 | OVF 826 / 22 | ok / 0 | n/a | n/a |
| inventory overview | 390 | ok / 9 | ok / 0 | ok / 9 | ok / 0 | ok / 9 | ok / 0 |
| inventory overview | 768 | OVF 797 / 9 | ok / 0 | OVF 826 / 9 | ok / 0 | n/a | n/a |
| inventory items | 390 | ok / 16 | ok / 0 | ok / 16 | ok / 0 | ok / 16 | ok / 0 |
| inventory items | 768 | OVF 797 / 20 | ok / 0 | OVF 826 / 20 | ok / 0 | n/a | n/a |
| inventory item show | 390 | ok / 9 | ok / 0 | ok / 9 | ok / 0 | ok / 9 | ok / 0 |
| inventory item show | 768 | OVF 797 / 9 | ok / 0 | OVF 826 / 9 | ok / 0 | n/a | n/a |
| inventory purchase form | 390 | ok / 19 | ok / 0 | ok / 19 | ok / 0 | ok / 19 | ok / 0 |
| inventory purchase form | 768 | OVF 797 / 19 | ok / 0 | OVF 826 / 19 | ok / 0 | n/a | n/a |
| inventory purchases | 390 | ok / 18 | ok / 0 | ok / 18 | ok / 0 | ok / 18 | ok / 0 |
| inventory purchases | 768 | OVF 797 / 18 | ok / 0 | OVF 826 / 18 | ok / 0 | n/a | n/a |
| inventory purchase show | 390 | ok / 9 | ok / 0 | ok / 9 | ok / 0 | ok / 9 | ok / 0 |
| inventory purchase show | 768 | OVF 797 / 9 | ok / 0 | OVF 826 / 9 | ok / 0 | n/a | n/a |
| inventory movements | 390 | ok / 17 | ok / 0 | ok / 17 | ok / 0 | ok / 17 | ok / 0 |
| inventory movements | 768 | OVF 797 / 17 | ok / 0 | OVF 826 / 17 | ok / 0 | n/a | n/a |
| expenses list | 390 | ok / 19 | ok / 0 | ok / 19 | ok / 0 | ok / 19 | ok / 0 |
| expenses list | 768 | OVF 797 / 21 | ok / 0 | OVF 826 / 19 | ok / 0 | n/a | n/a |
| expense form | 390 | ok / 18 | ok / 0 | ok / 18 | ok / 0 | ok / 18 | ok / 0 |
| expense form | 768 | OVF 797 / 18 | ok / 0 | OVF 826 / 18 | ok / 0 | n/a | n/a |
| expense show | 390 | ok / 8 | ok / 0 | ok / 8 | ok / 0 | ok / 8 | ok / 0 |
| expense show | 768 | OVF 797 / 8 | ok / 0 | OVF 826 / 8 | ok / 0 | n/a | n/a |
| expenses P&L | 390 | ok / 15 | ok / 0 | ok / 15 | ok / 0 | ok / 15 | ok / 0 |
| expenses P&L | 768 | OVF 797 / 15 | ok / 0 | OVF 826 / 15 | ok / 0 | n/a | n/a |
| payroll runs | 390 | ok / 17 | ok / 0 | ok / 17 | ok / 0 | ok / 17 | ok / 0 |
| payroll runs | 768 | OVF 797 / 17 | ok / 0 | OVF 826 / 17 | ok / 0 | n/a | n/a |
| payroll run show | 390 | ok / 9 | ok / 0 | OVF 403 / 9 | ok / 0 | ok / 9 | ok / 0 |
| payroll run show | 768 | OVF 797 / 11 | ok / 0 | OVF 826 / 11 | ok / 0 | n/a | n/a |
| payroll structure edit | 390 | ok / 12 | ok / 0 | ok / 12 | ok / 0 | ok / 13 | ok / 0 |
| payroll structure edit | 768 | OVF 797 / 13 | ok / 0 | OVF 826 / 13 | ok / 0 | n/a | n/a |
| payroll entry | 390 | ok / 15 | ok / 0 | ok / 15 | ok / 0 | ok / 15 | ok / 0 |
| payroll entry | 768 | OVF 797 / 15 | ok / 0 | OVF 826 / 15 | ok / 0 | n/a | n/a |
| analytics | 390 | OVF 411 / 20 | ok / 0 | OVF 411 / 20 | ok / 0 | OVF 411 / 20 | ok / 0 |
| analytics | 768 | OVF 797 / 20 | ok / 0 | OVF 826 / 20 | ok / 0 | n/a | n/a |
| records tab | 390 | ok / 9 | ok / 0 | ok / 9 | ok / 0 | ok / 9 | ok / 0 |
| records tab | 768 | OVF 791 / 9 | ok / 0 | OVF 826 / 9 | ok / 0 | n/a | n/a |
| gst | 390 | ok / 22 | ok / 0 | ok / 22 | ok / 0 | ok / 22 | ok / 0 |
| gst | 768 | OVF 791 / 22 | ok / 0 | OVF 826 / 22 | ok / 0 | n/a | n/a |
| doctor schedule | 390 | ok / 40 | ok / 0 | ok / 33 | ok / 0 | ok / 47 | ok / 0 |
| doctor schedule | 768 | OVF 791 / 54 | ok / 0 | OVF 826 / 54 | ok / 0 | n/a | n/a |
| doctors list | 390 | ok / 13 | ok / 0 | ok / 13 | ok / 0 | ok / 13 | ok / 0 |
| doctors list | 768 | OVF 791 / 22 | ok / 0 | OVF 826 / 22 | ok / 0 | n/a | n/a |
| follow-ups | 390 | ok / 21 | ok / 0 | ok / 20 | ok / 0 | ok / 20 | ok / 0 |
| follow-ups | 768 | OVF 791 / 33 | ok / 0 | OVF 826 / 20 | ok / 0 | n/a | n/a |
| emi plans | 390 | ok / 15 | ok / 0 | ok / 15 | ok / 0 | ok / 15 | ok / 0 |
| emi plans | 768 | OVF 791 / 15 | ok / 0 | OVF 826 / 15 | ok / 0 | n/a | n/a |
| attendance | 390 | ok / 16 | ok / 0 | ok / 16 | ok / 0 | ok / 16 | ok / 0 |
| attendance | 768 | OVF 791 / 26 | ok / 0 | OVF 826 / 21 | ok / 0 | n/a | n/a |
| employees | 390 | ok / 14 | ok / 0 | ok / 14 | ok / 0 | ok / 14 | ok / 0 |
| employees | 768 | OVF 791 / 24 | ok / 0 | OVF 826 / 14 | ok / 0 | n/a | n/a |
| settings | 390 | ok / 15 | ok / 0 | ok / 15 | ok / 0 | ok / 15 | ok / 0 |
| settings | 768 | OVF 791 / 15 | ok / 0 | OVF 826 / 15 | ok / 0 | n/a | n/a |
| users | 390 | ok / 13 | ok / 0 | ok / 13 | ok / 0 | ok / 13 | ok / 0 |
| users | 768 | OVF 791 / 13 | ok / 0 | OVF 826 / 13 | ok / 0 | n/a | n/a |
| services | 390 | ok / 14 | ok / 0 | ok / 14 | ok / 0 | ok / 14 | ok / 0 |
| services | 768 | OVF 791 / 34 | ok / 0 | OVF 826 / 34 | ok / 0 | n/a | n/a |
| audit log | 390 | ok / 24 | ok / 0 | ok / 24 | ok / 0 | ok / 24 | ok / 0 |
| audit log | 768 | OVF 791 / 34 | ok / 0 | OVF 826 / 34 | ok / 0 | n/a | n/a |
| profile | 390 | ok / 14 | ok / 0 | ok / 14 | ok / 0 | ok / 14 | ok / 0 |
| profile | 768 | OVF 791 / 15 | ok / 0 | OVF 826 / 14 | ok / 0 | n/a | n/a |
| help | 390 | ok / 7 | ok / 0 | ok / 7 | ok / 0 | ok / 7 | ok / 0 |
| help | 768 | OVF 791 / 7 | ok / 0 | OVF 826 / 7 | ok / 0 | n/a | n/a |

## Known residual items

* Dental chart at 390px: the 16 teeth in a row are 40px wide (71px tall), 4px short of 44px; 16 x 44px would not fit a phone, so it stays as designed. Fine at 768px.
* New bill form: one select2 service picker inside the bill-items row measures 31px high (the row template is squeezed; it was not reduced further to avoid changing the bill grid). The row's other controls are 44px.
* Measured screens use demo data; very long real names, many rows or very wide DataTables columns scroll inside their card instead of the page, which is intended but was not exhaustively tried.
* Hindi was not measured at 768px. Only the admin role was measured. Real touch behaviour (hit areas, momentum scrolling, iOS keyboards, `dvh` support on old browsers) was not tested on a device. PDF/print views were not touched.
* Headless Chrome cannot emulate `pointer: coarse`, so rules key on width, not on touch capability: a narrow desktop window also gets 44px controls.
