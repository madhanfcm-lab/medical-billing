# Phase 9: Multilingual support (English default, Tamil, Hindi)

The interface can be used in **English (default), Tamil (தமிழ்) and Hindi (हिन्दी)**. English output is unchanged: every
string is still written in English in the source, so a missing translation can only ever show English, never a key like
`menu.foo`. This is a **substantial but not complete** translation (see "What is still English" below): do not present it
to a customer as "fully Tamil / Hindi".

## How it works

* **String keys are the English text** (Laravel JSON translation files `lang/ta.json`, `lang/hi.json`), e.g.
  `{{ __('Register patient') }}`. There is no `lang/en.json`: English is the key. Group files exist only where Laravel
  needs them: `lang/{en,ta,hi}/validation.php`, `auth.php`, `passwords.php`, `pagination.php`, and `ui.php` (DataTables and
  Select2 wording). `lang/{ta,hi}/ui_js.php` is generated (`php artisan i18n:coverage --sync-js`) from the JSON files and
  holds the strings the browser scripts use.
* **Placeholders** are `:v1`, `:v2`… (e.g. `Your plan ended on :v1.`), filled by `__('…', ['v1' => …])`. A test fails if a
  translation drops or adds a placeholder.
* **Picking the language** (`App\Http\Middleware\SetLocale`, in the `web` group): the signed-in login's saved choice
  (`users.locale` / `patient_accounts.locale`), else the session, else the `clinic_locale` cookie (public website visitors,
  1 year), else English. Unknown values fall back to English. The API (Phase 10) is outside the `web` group and is unaffected.
* **Switching**: `POST /locale` (`locale.switch`, throttled, open to everyone, validated against `config/i18n.php`). It
  stores the choice in the session and cookie and, when signed in, on the login (`saveQuietly`, no audit entry). Switchers:
  staff top bar and login page (`partials.locale-switcher`, Bootstrap dropdown), public website header and patient portal
  (`partials.locale-switcher-site`, a plain `<select>` form because those layouts load no Bootstrap JS).
* **Adding a language**: add a row in `config/i18n.php`, `lang/<code>.json` and `lang/<code>/*.php`.
* **Fonts**: `partials.i18n-head` loads Noto Sans Tamil / Noto Sans Devanagari from Google Fonts (the existing CDN approach)
  only when that language is active; `public/css/modules/i18n.css` sets the font stack and a little extra line height.
  Verified in headless Chrome (staff dashboard, list, calendar, invoice form, login, public booking page).
* `<html lang>` follows the language; dates use `translatedFormat` for day and month names; relative times ("46 seconds
  ago") are translated by Carbon.

## What is translated

* Layout, sidebar, top bar, login/registration, dashboard, patients, appointments (list, forms, slip, calendar), billing
  (bills, receipts, payments), EMI, visits, follow-ups, enquiries, patient portal, profile, settings, users, masters
  (services, doctors, departments, branches), attendance, salary, reports, the Phase 2-8 screens (dental, records,
  inventory, expenses/P&L, GST, analytics, payroll, audit, employees).
* **Enum labels**: every `label()` goes through `__()`. The stored value never changes (`partially_paid`, `bank_transfer`…).
  The two places that copy a label into stored text (follow-up contact log, an employee's default designation) force
  English (`Locales::inEnglish`).
* **Validation messages**: Laravel's rules and common field names (`lang/{ta,hi}/validation.php`) plus the project's own
  Form Request messages and the flash messages (`success` / `error`) set by controllers and services.
* **DataTables** (search, paging, info, empty) and **Select2** wording, SweetAlert confirmations and the toasts in the shared
  scripts, **FullCalendar** (locale, button texts; month/day names come from the browser's Intl).
* Public website: navigation, header/footer, booking form and contact/doctor/branch labels. Patient portal: all screens.

## Decisions (and why)

* **Numbers, money and dates stay Western/Indian format** (`₹1,23,456.50`, `17-11-2026`): a clinic's staff read bills in
  this format; changing digits would make receipts harder to compare.
* **Loan words kept in English** where that is how clinics speak: EMI, UHID, GST/GSTIN/HSN/SAC, UPI, WhatsApp, SMS, PDF,
  Excel, X-ray (Tamil written phonetically, e.g. எக்ஸ்-ரே), brand/theme names. Dental terms that patients hear in English
  (crown, filling, implant, bridge, root canal) are written phonetically in Tamil/Hindi script with the plain meaning where
  one exists. "Appointment" is அப்பாயின்ட்மென்ட் / अपॉइंटमेंट; "follow-up" is பின்தொடர்வு / फ़ॉलो-अप.
* **Patient-entered data is never translated** (names, addresses, notes, doctor and service names, clinic website text).
* **PDFs stay English in every language.** dompdf's bundled DejaVu fonts have no Tamil, and dompdf cannot shape Indic
  scripts (it has no complex-text layout: vowel signs and conjuncts would be drawn in the wrong order even with a Noto
  font). No Noto font is available offline in this environment and bundling would not fix the shaping problem anyway.
  `Locales::pdfView()` renders every PDF (invoice, receipt, payslip, report, subscription invoice) in English whatever
  language the screen is in. The **on-screen print view** of an invoice/receipt/slip (browser Print) *is* translated, and
  the browser prints Tamil/Hindi correctly. To get Tamil/Hindi PDFs later, generate them with a browser engine (headless
  Chromium / wkhtmltopdf with Noto) instead of dompdf.
* **Excel exports** use the language of the user who exports (Unicode is fine in Excel).
* Staff-facing legal/accounting explanation text on the module screens is long; where it is not translated it shows in English.

## What is still English (honest list)

Run `php artisan i18n:coverage` for the live numbers. At the time of writing (2716 translatable strings; TA and HI are
identical because every translated string exists in both):

| Area | Strings | TA | HI | Plain text left in English |
| --- | --- | --- | --- | --- |
| config | 27 | 27 (100%) | 27 (100%) |  |
| enums | 110 | 105 (95.5%) | 105 (95.5%) |  |
| php (messages) | 345 | 344 (99.7%) | 344 (99.7%) |  |
| scripts | 48 | 48 (100%) | 48 (100%) |  |
| views/(root) | 148 | 16 (10.8%) | 16 (10.8%) | 0 |
| views/analytics | 25 | 23 (92%) | 23 (92%) | 0 |
| views/appointments | 112 | 112 (100%) | 112 (100%) | 0 |
| views/attendance | 39 | 39 (100%) | 39 (100%) | 0 |
| views/audit | 19 | 18 (94.7%) | 18 (94.7%) | 0 |
| views/auth | 23 | 23 (100%) | 23 (100%) | 0 |
| views/branches | 52 | 49 (94.2%) | 49 (94.2%) | 0 |
| views/dashboard | 56 | 56 (100%) | 56 (100%) | 0 |
| views/dental | 149 | 148 (99.3%) | 148 (99.3%) | 0 |
| views/departments | 13 | 13 (100%) | 13 (100%) | 0 |
| views/doctors | 66 | 63 (95.5%) | 63 (95.5%) | 0 |
| views/emi | 122 | 122 (100%) | 122 (100%) | 0 |
| views/employees | 39 | 38 (97.4%) | 38 (97.4%) | 0 |
| views/enquiries | 49 | 49 (100%) | 49 (100%) | 0 |
| views/errors | 3 | 3 (100%) | 3 (100%) | 0 |
| views/expenses | 148 | 143 (96.6%) | 143 (96.6%) | 0 |
| views/followups | 72 | 72 (100%) | 72 (100%) | 0 |
| views/gst | 20 | 19 (95%) | 19 (95%) | 0 |
| views/inventory | 188 | 185 (98.4%) | 185 (98.4%) | 0 |
| views/invoices | 144 | 142 (98.6%) | 142 (98.6%) | 0 |
| views/layouts | 35 | 35 (100%) | 35 (100%) | 0 |
| views/partials | 108 | 108 (100%) | 108 (100%) | 0 |
| views/patients | 144 | 140 (97.2%) | 140 (97.2%) | 0 |
| views/payments | 35 | 35 (100%) | 35 (100%) | 0 |
| views/payroll | 150 | 147 (98%) | 147 (98%) | 0 |
| views/platform | 92 | 35 (38%) | 35 (38%) | 0 |
| views/portal | 73 | 73 (100%) | 73 (100%) | 0 |
| views/profile | 28 | 28 (100%) | 28 (100%) | 0 |
| views/records | 113 | 113 (100%) | 113 (100%) | 0 |
| views/reports | 19 | 19 (100%) | 19 (100%) | 0 |
| views/salary | 26 | 26 (100%) | 26 (100%) | 0 |
| views/services | 20 | 20 (100%) | 20 (100%) | 0 |
| views/settings | 22 | 22 (100%) | 22 (100%) | 0 |
| views/subscription | 41 | 38 (92.7%) | 38 (92.7%) | 0 |
| views/users | 35 | 35 (100%) | 35 (100%) | 0 |
| views/visits | 28 | 28 (100%) | 28 (100%) | 0 |
| views/website | 269 | 123 (45.7%) | 123 (45.7%) | 0 |
| views/website-admin | 263 | 37 (14.1%) | 37 (14.1%) | 0 |
| TOTAL | 2716 | 2136 (78.6%) | 2136 (78.6%) | 0 fragments |

(A string used in several areas is counted in each, so the TOTAL row is lower than the sum.) Concretely:

* **Not translated at all**: the "How it works" help page (`views/help.blade.php`, the `(root)` row), the website
  administration screens (`website-admin`, 14%), the super-admin platform screens (38%), `mail/` (the one e-mail template),
  and the marketing body of the public website pages (home, about, treatments, technology, resources: 46% overall, mostly
  headings built from several pieces and long paragraphs). Website text the clinic enters itself (treatments, doctors,
  articles, hours, reviews) is data and is shown as entered.
* **Partly**: the longest explanatory paragraphs on module screens (about 100 sentences, mostly in expenses/P&L, inventory,
  payroll, branches, subscription) remain English; labels, buttons, headings, table columns, statuses, placeholders and
  messages are translated.
* **Not localised on purpose**: PDFs (English), numbers/currency/date digits, flatpickr date-picker month names, the
  Chart.js axis labels, the WhatsApp message texts that staff send to patients (not translated; check them separately).
* `i18n:coverage --missing=ta` lists every missing key with its file; `--unwrapped` lists plain text still outside `__()`;
  `--min=NN` makes the command fail below a percentage (usable in CI).

## How the existing screens were converted (so the rest can be done the same way)

Static Blade text and `placeholder` / `title` / `aria-label` attributes were wrapped in `__('…')` by a one-off script that
only touches text between tags (never scripts, styles, PHP, `{{ }}`), then text mixed with `{{ $x }}` was turned into
`__('… :v1 …', ['v1' => $x])`, `'label' =>`/`'text' =>`… values in arrays were wrapped, controller flash messages, Form Request
messages and enum labels likewise. Everything is reviewed by the full existing test-suite, which passes unchanged
(English output is byte-for-byte the same except that a few apostrophe-containing strings are printed with `{!! !!}` so the
raw `'` is preserved; translation files are trusted developer content, and strings with `:v` placeholders always use `{{ }}`).

## Files

* New: `config/i18n.php`, `app/Support/Locales.php`, `app/Support/TranslationScanner.php`,
  `app/Http/Middleware/SetLocale.php`, `app/Http/Controllers/LocaleController.php`, `app/Console/Commands/I18nCoverage.php`,
  `routes/modules/i18n.php`, `database/migrations/2026_12_09_100001_add_locale_to_users_and_patient_accounts.php`,
  `lang/**`, `public/css/modules/i18n.css`, `resources/views/partials/{locale-switcher,locale-switcher-site,i18n-head,i18n-js}.blade.php`,
  `tests/Feature/I18nTest.php`.
* Shared files touched (small): `bootstrap/app.php` (register `SetLocale` in the web group), `resources/views/layouts/*`,
  `partials/{topbar,sidebar,assets-head,assets-scripts}.blade.php`, portal and website layouts (language attribute, switcher,
  font), every Blade view (text wrapped), enums (`label()`), controllers/services/requests (messages), `public/js/*.js`
  (`window.t()`), the six `Pdf::loadView` call sites (now `Locales::pdfView`).

## Setup

`php artisan migrate` (adds nullable `users.locale` and `patient_accounts.locale`). No seeding, no config. Optional:
`php artisan i18n:coverage --sync-js` after editing `lang/*.json` (regenerates the script dictionaries).

## Known limits

* Translations were written by the build agent, not a native-speaker reviewer: have a Tamil and a Hindi speaker read the
  main screens before launch (billing wording in particular).
* Tamil and Hindi strings are longer: a few narrow table headers and badges wrap (`i18n.css` allows it); long Tamil
  sidebar labels wrap onto two lines.
* The date-picker (flatpickr) and chart labels stay English/numeric.
* No right-to-left languages are supported (none requested); `config/i18n.php` has a `dir` column for that day.
