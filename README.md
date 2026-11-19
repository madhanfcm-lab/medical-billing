# Clinic Billing

A medical billing and front-desk system for small clinics (dental and other specialties), designed for **one person at the front desk
doing everything**: register, record the visit, bill, take payment, print the receipt. It is **not** a hospital management system (HMS). It covers exactly:
patients, visits, billing, payments, EMI / instalment plans, follow-ups, employee attendance, manual salary entries,
reports, and an audit log.

- Currency **₹** (Indian digit grouping: ₹1,23,456.50) · dates **DD-MM-YYYY** · timezone **Asia/Kolkata**
- Laravel 12 · PHP 8.2+ · MySQL 8 · Blade + Bootstrap 5 · DataTables (server-side) · Select2 · SweetAlert2 · Toastr · Chart.js
- barryvdh/laravel-dompdf (PDFs) · maatwebsite/excel (exports) · spatie/laravel-permission (roles) · Laravel Breeze (login scaffolding only: staff sign-in and its rate-limited `LoginRequest`; no self-registration for staff)

> **Why Laravel 12 and not 11?** Every Laravel 11 release now has published security advisories, and Composer refuses to
> install it. For a system that stores patient and money records I did not switch that safety check off. The code is
> ordinary Laravel and would run unchanged on 11.

---

## Architecture: two independent projects

| Project | What it is | Database |
| --- | --- | --- |
| **`clinic-billing`** (this repository) | One Laravel 12 application with six surfaces: a **Coming soon** page at `/`; the product's **marketing site** (features, pricing, Book a Demo, privacy, terms) on the marketing host; the **patient portal**; the **clinic admin panel**; the **super-admin / platform panel**; and the **REST API v1** (`/api/v1`). It also receives the **Razorpay subscription webhook** (`/webhooks/razorpay`). | One MySQL database, `clinic_billing`. Clinics (organizations) are isolated from each other by `organization_id` (global Eloquent scopes, tested by `TenancyTest` and `ClinicIsolationTest`). |
| **`harya-website`** (`/Users/ology/Projects/ai/harya-website`) | The separate, static public website of Harya Dental Care. A small Laravel app of hard-coded Blade views: **no database, no CMS, no login, no admin area**. | None. |

The two share no code, database or deployment. The only connection is a link: the static site's "Patient Login" points to this app's patient-portal login URL (its `PATIENT_PORTAL_URL` setting). This app serves **no** clinic website, has no website CMS, and its branches and doctors carry no website fields (the old website module and its columns were removed by migrations `2027_03_10_100000` and `2027_03_11_100000`).

### Local run (this app)

```bash
composer install
cp .env.example .env && php artisan key:generate    # then set DB_DATABASE / DB_USERNAME / DB_PASSWORD in .env
php artisan migrate && php artisan db:seed --class=RolesAndPermissionsSeeder
php artisan clinic:make-owner you@yourcompany.com
php artisan serve --port=8002                        # http://127.0.0.1:8002
php artisan schedule:work                            # in a second terminal: runs the three scheduled jobs
```

### MySQL users (no secrets in the repository)

Run the app and the test tooling under **different, limited MySQL logins**, never root. Names are conventions; passwords live only in your own `.env`, which is never committed.

- **Application user** (`clinic_billing_app`): privileges only on the `clinic_billing` database. Set as `DB_USERNAME` / `DB_PASSWORD`.
- **Test tooling login** (`GATE_DB_USERNAME` / `GATE_DB_PASSWORD`): may create and drop only databases named `zz_clinic_gate_*`. It is read by `scripts/mysql-gate/` and never by the application. It cannot touch `clinic_billing`.
- Other `.env` keys by name: `DB_HOST`, `DB_PORT`, `DB_DATABASE`; host separation `HOST_SEPARATION`, `HOST_MARKETING`, `HOST_APP`, `HOST_ADMIN`, `BASE_DOMAIN`, `PATH_SITES`; marketing identity `PRODUCT_*`; billing `ALLOW_SIGNUP`, `TRIAL_DAYS`, `PRICE_PER_BRANCH`, `RAZORPAY_*`; the full list is in `.env.example` and `docs/DEPLOYMENT.md`.

### Host separation

With `HOST_SEPARATION=true` (it defaults to on when `APP_ENV=production`), each surface answers only on its own host (`config/hosts.php`):

| Setting | Serves |
| --- | --- |
| `HOST_MARKETING` | the marketing site and the Coming soon page (`www.` of it redirects here) |
| `HOST_APP` | clinic sign-in and staff area, the patient portal, the REST API and the Razorpay webhook |
| `HOST_ADMIN` | the platform owner's panel |

The values are bare host names (no scheme, no port) and default to `yourproduct.localhost`, `app.yourproduct.localhost` and `admin.yourproduct.localhost`: placeholders to replace for a real deployment. With separation off, a plain `http://127.0.0.1:8002` run works unchanged. `BASE_DOMAIN` adds a subdomain per clinic (`clinicname.yourdomain.com`; wildcard DNS and certificate) and `PATH_SITES` (default true) keeps the `/clinicname` path addresses working.

### Security headers

The `App\Http\Middleware\SecurityHeaders` middleware adds the baseline browser security headers (including a Content-Security-Policy) to every response; its switches and the list of allowed external script, style and font hosts are in `config/security.php` (`SECURITY_HEADERS`, `SECURITY_CSP`, `SECURITY_CSP_REPORT_ONLY`, `SECURITY_HSTS`). The views still contain inline scripts and styles, so the policy restricts where resources may load from but does not block inline script; `config/security.php` states these limits. `SecurityHeadersTest` covers it.

---

## Scope, specialties and languages

- **Not a hospital management system.** This is a billing and front-desk system for small clinics. It has no pharmacy, lab or ward management.
- **English only.** The screens and the printed documents are in English. Tamil and Hindi were removed, along with the language switcher.
- **Two themes: Light and Dark**, with one brand accent colour and the clinic logo. The extra staff themes were removed.
- **Specialties.** Dental is optional and has its full module (tooth chart, treatment plans, clinical notes). Each clinic enables the specialties it uses:
  - *Structured templates* (consultation forms with their own fields): General Medicine, Physiotherapy (with a therapy plan and session tracker), Eye care, Dermatology.
  - *Basic templates* (complaint, history, examination, diagnosis, plan; extensible, not a full module): ENT, Orthopaedics, Paediatrics, Gynaecology, Custom.
  
  The specialty presets (departments, services with starting fees, inventory categories) are configuration only. They create no patients or bills.
- **Inventory accounting.** Stock is valued at a **moving weighted average** per item and branch. Purchase returns go back to the supplier at the current average, usage can be reversed, and a reconciliation report checks the stock. The profit and loss screen has a billed-basis **Inventory cost** line; the cash column is unchanged. Details: `docs/phase-a3-inventory-accounting.md`.

**Documentation:** [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) (production checklist, environment variables, backups, rollback, specialty review) · phase documents: [`docs/phase-a3-inventory-accounting.md`](docs/phase-a3-inventory-accounting.md), [`docs/phase-b1-consultations.md`](docs/phase-b1-consultations.md) · the transformation plan: [`docs/transformation/PLAN.md`](docs/transformation/PLAN.md).

---

## 1. Quick start

**Requirements:** PHP 8.2+ (with `pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`, `xml`), Composer 2, MySQL 8.
There is **no Node / npm step**: front-end libraries load from public CDNs, and the app's own CSS/JS live in `public/`.
(A server with no internet access needs those libraries vendored locally. See *Offline use* below.)

```bash
# 1. dependencies and config
composer install
cp .env.example .env
php artisan key:generate

# 2. database  (create it as a MySQL administrator, grant a limited app user on it only, and put that user in DB_USERNAME / DB_PASSWORD)
mysql -u <admin> -p -e "CREATE DATABASE clinic_billing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

# 3. tables and system data (roles and permissions; no demo data)
php artisan migrate
php artisan db:seed --class=RolesAndPermissionsSeeder
php artisan storage:link          # optional: the logo is served by the app and does not need it

# 4. create your platform owner login (asks for a password, or generates one)
php artisan clinic:make-owner you@yourcompany.com

# 5. run it
php artisan serve --port=8002     # http://127.0.0.1:8002
```

### Setting up the first clinic

Sign in as the platform owner. A fresh install has one placeholder clinic, "My Clinic", marked **Setup pending**. Open **Customers** and press **Set up this clinic** to enter its name, specialty, branch details and first clinic admin. A placeholder is not counted as a customer until it is set up. Do not add test patients or bills to it: any real record turns it into a configured clinic for good.

A fresh install has **no demo data**. A clinic admin login is created only when `ADMIN_EMAIL` is set (see *Configuration*). For a demo or a test database only, run `php artisan db:seed --class=DemoDataSeeder` (see *Demo logins*).

For production, follow **[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)**.

The composer scripts are convenience wrappers (`composer.json`). `composer setup` runs `composer install`, creates `.env` if missing, `key:generate`, `migrate --force`, `db:seed --force` (which runs `DatabaseSeeder`: roles and permissions, plus a clinic admin only if `ADMIN_EMAIL` is set) and `storage:link --force`. It loads **no** demo data. `composer demo` runs `migrate:fresh --seed --force`, which **drops every table first**, then seeds the same system data, again with no demo data. Use neither on a database that holds data.

### Demo logins

Demo data is **not** loaded by default. `php artisan db:seed --class=DemoDataSeeder` loads the demo clinic below. Never run it in production. Change or delete these logins before real use.

| Role | Email | Password |
| --- | --- | --- |
| Admin | `admin@clinic.test` | `Admin@12345` |
| Receptionist | `rita@clinic.test` | `Demo@12345` |
| Doctor (Dr. Anil Rao) | `dr.rao@clinic.test` | `Demo@12345` |

**The demo clinic** contains 12 patients, 3 doctors, 12 services, 18 invoices (paid / part-paid / unpaid / cancelled, with
discounts and GST), the textbook EMI plan (**braces ₹30,000 at ₹3,000 a month**, one instalment paid, one part-paid, so
overdue money shows on the dashboard), follow-ups in every status, 5 employees with 10 days of attendance and last
month's salary entries. It is built through the real services, so every number, receipt and audit entry is genuine.

### Scheduler (important)

Three scheduled jobs keep statuses and stored data current (`routes/console.php`). On a server add one cron line; on your own machine run `php artisan schedule:work` instead (it stays in the foreground and runs due jobs every minute):

```cron
* * * * * cd /path/to/clinic-billing && php artisan schedule:run >> /dev/null 2>&1
```

| Time | Command | What it does |
| --- | --- | --- |
| 00:10 | `emi:mark-overdue` | Flags unpaid EMI instalments past their due date as Overdue |
| 00:15 | `followups:mark-missed` | Marks scheduled follow-ups from before today as Missed |
| 00:20 | `expenses:generate-recurring` | Creates due recurring expenses (as "submitted") for approval |

Lists and the dashboard also work the two status jobs out live, so nothing is wrong if a night is missed. The jobs just keep stored
statuses tidy. Run any of them by hand any time, for example: `php artisan emi:mark-overdue`.

---

## 2. The front-desk workflow (read this first)

**The patient's page is the desk.** Everything for one patient happens on that one page. You never go hunting through
Bills, Receipts and Visits. (The same guide is inside the app: *How it works* in the menu.)

```
 Search  ──►  Patient page  ──►  New bill (slide-over)  ──►  back on the patient page with Print buttons
                  │                 doctor · services · discount · "paying now"
                  ├──►  Receive payment      pays old dues, oldest bill first, one combined receipt
                  └──►  More: Record visit · Set follow-up · New EMI plan
```

### A new patient walks in
1. **Search first**: type a name or phone in the top bar (press <kbd>/</kbd> from anywhere).
2. **Not found?** The search offers *“Register … as a new patient”* and carries what you typed into the form.
3. Fill **name, gender and mobile** (age is enough; date of birth is optional). Everything else is folded away.
4. **Register & start bill**: the patient page opens with the bill panel already open.
5. In the panel: choose the doctor, add services (prices fill in), add a discount if allowed, type **Paying now** (or *Pay full*),
   pick Cash / UPI / Card…, and **Save bill**. *Also record today's visit* is on by default, so the visit is saved too.
6. You are back on the patient page with **Print bill / Print receipt** buttons.

### The same patient comes back
1. **Search** by name or phone. The result shows a red *“owes ₹…”* pill if they have unpaid bills.
2. Their page leads with **Balance due**, **what has already happened today**, and a **timeline** of every visit, bill, payment and follow-up.
3. **Owes from last time?** Click **Receive payment**, enter what they hand over. It is applied to the **oldest unpaid bill first**
   and then the next; you see the split before confirming, and one combined receipt is printed.
4. **New treatment today?** Click **New bill**. It is a separate bill; old bills are untouched.
5. **Partial or pay-later?** Save the bill with a smaller amount (or 0). The rest stays as *Due* until received.

### Appointments
Book from a patient's page (**More → Book appointment**), the top-bar **+ New** menu, or **Appointments**. A new booking is **Awaiting confirmation**:
ring or WhatsApp the patient (the WhatsApp button has the message ready), then click **Confirm** and record how they confirmed.
Changing the day, time or doctor of a confirmed appointment sends it back to *Awaiting confirmation*. A doctor cannot be booked twice at the same time (the desk can
choose **Book anyway**), and that holds across branches. When the patient arrives press **Arrived**: it opens today's visit and lands on their page, where the bill is made.
A printable **slip** is available for the patient. *Needs confirmation* is the list to work through each morning.

#### The appointment calendar (Appointments → Calendar)
A real calendar of the same appointments: **Day, Week, Month and Agenda** views, filtered by doctor, status, type and date (and by branch when you are looking at *All branches*). It is not a separate system: it reads and
writes the same appointments, rules and audit trail as the list.
- **Click an empty time** to book it (the pop-up fills in the day, time and doctor, and offers that doctor's free times as buttons). **Drag an appointment** to another day or time to reschedule it. Both follow exactly the same rules as the form;
  if the doctor is busy you are asked whether to move it anyway, and a confirmed appointment goes back to *Awaiting confirmation*. Colours show the status. Click an appointment for its details and quick actions
  (Confirm, Arrived, **Completed**, No-show, Cancel, Edit).
- **A walk-in who is not registered yet** can be added in the same booking pop-up (*Not registered yet? Add new patient*). It is saved together with the appointment, so a refused booking never leaves a half-registered patient behind.
- **Appointment type** (Consultation, Follow-up, Treatment, Check-up, Emergency) is optional. **Completed** is the last step after *Arrived*; the front desk, or the doctor the appointment is with, can mark it.
- **Booking requests** (phone, WhatsApp and walk-in enquiries) wait in a panel beside the calendar: press **Book** to turn one into an appointment (the person becomes a patient only then, matched on mobile *and* name so nobody is registered twice).
- **Doctor working hours (admin): Masters → Doctors → the clock button.** Per doctor and per branch: working days, opening and closing time, an optional break, and the slot length; plus **leave and blocked time** (whole days, or a time range, for one branch or all).
  Once a doctor has hours, a booking outside them, in the break, on a day off or during leave is refused (the *Book anyway* tick only overrides a double-booking, never working hours). **A doctor with no hours set has no restriction**, exactly as before.
  Pick a doctor on the calendar to see the shaded off-hours, break and leave. Saving hours never moves or cancels existing appointments; it tells you how many upcoming ones no longer fit.
- The doctor is locked while a booking or move is saved, so two desks cannot take the same slot at the same moment.
- Every booking, move, confirmation, cancellation, arrival, completion and no-show also fires an `App\Events\AppointmentActivity` event (after the save is committed). **Nothing listens to it yet**: that is the single place to add reminders later (WhatsApp, SMS, e-mail) without touching the booking code.
- Times are the clinic's own (`APP_TIMEZONE`) and are never converted: 10:30 is 10:30 on every screen, whatever the browser's time zone.

### Selling it to several clinics (multi-tenant)
One installation and one database can serve many clinics (*organizations*). Each clinic only ever sees its own branches, staff, patients, bills, settings and logo, and its
numbers (patient IDs, invoices, receipts) start from 1 on their own. This is enforced in one place for every query, and `tests/Feature/TenancyTest.php` tries to break it.
- **Sign-up:** set `ALLOW_SIGNUP=true` and clinics register themselves at `/start`: they get an organization, a *Main Branch*, an admin login and a free trial (`TRIAL_DAYS`).
- **Pricing per branch:** every organization has *Branches they pay for* (`DEFAULT_BRANCH_LIMIT`, normally 1). They cannot add or re-activate a branch beyond it; a switched-off branch is free.
- **Your panel:** run `php artisan clinic:make-owner you@yourmail.com` (it asks for a password, or generates one), then sign in: you land on **Customers** (`/platform/organizations`). **New customer** creates a clinic, its first branch and its admin login, and shows a ready-to-send message (copy or WhatsApp) with the login; **Reset admin password** does the same later. There you can also see every clinic, change how many branches
  they pay for, suspend or re-activate (suspended staff are signed out), add notes. Your login belongs to no clinic and cannot open any clinic's data.
- **Money and cover:** each customer has a *price per branch per month*, a **paid until** date and *grace days*. **Record a payment** (months covered, amount, how, reference) and the cover moves forward from
  the day their current cover ends (paying early loses nothing; a lapsed customer restarts today). The latest payment can be undone. When cover ends: a reminder banner for the grace days (default 7),
  then the clinic becomes **read-only**: staff can still view, search and print everything but cannot save anything new; recording a payment restores it at once. *Suspend* switches a clinic off completely.
  A customer with no trial and no payment on record (such as an older install) is never restricted.
- **What you see:** **Customers** shows status (Paid / Trial / Overdue / Read-only / Suspended), branches used of paid, monthly amount, usage (patients, bills this month, logins), last sign-in, and
  summary figures (monthly revenue, collected this month, overdue and what is at stake), with filters. **Payments received** lists every payment; **Activity** is a log of everything you did to a customer
  (limits, price, suspensions, password resets, payments) with before and after values. Set `PRICE_PER_BRANCH` and `SUPPORT_CONTACT` in `.env`.
- **Every way of paying:** record cash, UPI, card, bank transfer or cheque yourself; customers can also **pay online** (Razorpay) from their own **Subscription** page (admin only): they pick 1, 3, 6 or 12 months,
  pay in the Razorpay window, and are covered at once. Both ways go into the same ledger. Online payments are confirmed twice over (the browser reports it, and Razorpay's webhook
  `/webhooks/razorpay` does too) and are counted only once. Even a read-only clinic can open the Subscription page and pay. Set the `RAZORPAY_*` keys; blank keys hide the online buttons.
- **Invoices:** every payment gets a numbered invoice (`SUB-2026-00001`, one series for all customers) with the period it covers; if your price includes GST, set `PLATFORM_GST_PERCENT` and it shows the split.
  The clinic's admin can open or download it from their Subscription page, you from the customer page, and it is e-mailed to them (PDF attached) when the payment is recorded.
- **Help a clinic (support mode):** on a customer's page, **Sign in as this clinic** puts you inside as their admin with a banner; **Return to the platform** brings you back. Starting and ending are logged, it does not count as the clinic
  signing in, and anything audited meanwhile is marked *support* in the clinic's own Audit log.
- **A web address per clinic:** set `BASE_DOMAIN=yourapp.com` (with wildcard DNS and certificate) and each clinic gets `clinicname.yourapp.com` (made from its name, or typed by you): its own login page with its name and
  logo, and only its own people can sign in there. The bare domain stays the neutral front door and is where you sign in.
- **E-mail confirmation:** with `REQUIRE_EMAIL_VERIFICATION=true`, a clinic that signs itself up must click the link e-mailed to it before using the system. People you or a clinic admin add are trusted.
- **Existing single-clinic installs** become the first organization with no branch limit; nothing changes for them. Not built yet: automatic reminders by e-mail before a subscription ends, and recurring (auto-debit) payments.

### Branches (one hospital, several locations)
Admin adds branches under **Branches** and ticks which branches each login works in (**Users**). Staff with more than one branch get a **branch switcher** in the top bar;
admins can use every branch, and **All branches** gives a combined view (new records made there go to the person's first branch).
Each branch keeps its own patients, visits, bills, receipts, EMI plans, follow-ups, appointments, staff attendance, salary entries and audit trail, and the dashboard and reports show the
branch you are in. **Separate per branch too: patients.** A patient is registered in one branch and only that branch sees them (search, lists, bills, appointments); the same person visiting another branch is registered there as well.
**Shared by all branches:** services, doctors, departments, settings and the number series
(patient IDs, invoice and receipt numbers never repeat across branches). **Reports** have a *Branch* picker (All branches, or one branch) so you can compare; the chosen branch is printed on the report, the Excel file and the PDF. A branch's own address and phone are printed on its bills and receipts. Existing data becomes the first branch, *Main Branch*.

### Doctor's fee, prices and new services (on the bill)
- **Choosing the doctor adds their consultation fee** as the first line (from *Masters → Doctors*). You can change its price or remove it
  (for a free follow-up); it stays removed until you pick a different doctor.
- **Prices don't have to be fixed.** Every line shows the *standard price* under the price box; if you lower (or raise) it, the line is
  flagged `↓ ₹300 less`, the total shows **Below standard prices**, and the saved bill remembers the standard price so you can always see
  how much was reduced. (This is separate from the discount, which needs a reason.)
- **Service not in the list?** Type its name in the service box and choose **Add “…” as a new service** (or pick *＋ Add a new service…*):
  name, category and usual price, and it is saved and used on the bill straight away. Anyone who can bill can do this; the full list
  stays admin-only under *Masters → Services*.

### How billing and payment fit together
| Term | Meaning |
| --- | --- |
| **Bill** (printed as *Invoice*, `INV-…`) | What was done and what it costs. Never deleted; an admin *cancels* it with a reason. |
| **Paid / Balance** | A bill is Unpaid → Partially paid → Paid. Updated automatically as money is received. |
| **Receipt** (`RCP-…`) | Proof of each payment. One *Receive payment* that covers several bills prints as one combined receipt (one row per bill, so each bill's history stays exact). |
| **EMI plan** | A *payment schedule* for a big treatment (e.g. braces ₹30,000 at ₹3,000 a month). It can stand alone, or **split one existing unpaid bill** (pick it on the EMI form). A bill that is on a plan is paid through the plan, never twice. |

**One place to take money.** *Receive payment* on the patient page is a single dialog with a tab for **Bills** (applied to the oldest unpaid bill)
and one tab per open **EMI plan** (applied to the oldest unpaid instalment). The two tabs exist because the rules differ, not because they are
different screens.

---

### What the app serves, and Enquiries
This application is the Coming soon page at the bare address, the product's marketing site (on its own host), the **patient portal**, the **clinic admin panel** and the **super admin panel**. A clinic's public website is **not** part of it (it is a separate static project), and a clinic's own address (`yourapp.com/clinicname` or `clinicname.yourdomain.com`) goes straight to that clinic's staff sign-in. Branches and doctors hold only what the system itself uses (a doctor's qualifications are printed on prescriptions and consultation documents).
- **Enquiries** (Front desk → *Enquiries*, with a count of new ones in the menu and on the dashboard): every enquiry from a phone call, WhatsApp or a walk-in (*Log an enquiry*) is saved here first. Staff mark it *Contacted* (with a note), *Close* it with a reason,
  or press **Book**: the person becomes a patient of that branch (matched on mobile number **and** name, so a family sharing a number stays separate) and the appointment form opens with their treatment, date and time filled in; saving it marks the enquiry *Booked*.
  Nobody becomes a patient and no doctor's slot is taken until staff have spoken to them. A double click is one enquiry. Enquiries entered before the website was removed keep their original *Website* source label.

## 3. Configuration

**Clinic logo, login picture and details: *Settings* (admin only, under *Setup* in the menu).** The *Branding* section at the top lets you
upload, replace or remove two pictures: the **logo** (menu, login page, every printed bill and receipt) and the **login page picture** (the left side of the sign-in screen).
They change at once. It is served by the app itself, so no `storage:link` is needed. Choose *Remove the current logo* to go back to the default icon.

**The menu** is a slim colour rail that opens when you move the mouse over it. Click **Pin menu open** at the bottom to keep it open (remembered on that computer).

Everything clinic-specific is under **Settings** (admin): name, logo, address, phone, e-mail, GSTIN, invoice / receipt /
patient-ID prefixes and the invoice footer. Changing a prefix affects only *new* numbers.

`.env` essentials:

| Key | Meaning |
| --- | --- |
| `DB_*` | MySQL connection |
| `APP_TIMEZONE` | `Asia/Kolkata` (all dates and "today" use this) |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `ADMIN_NAME` | A clinic admin created by `db:seed` **only when `ADMIN_EMAIL` is set** (blank by default). With no `ADMIN_PASSWORD`, a random password is generated and **printed once**, in every environment. No known default password is used for it. Re-running the seeder never overwrites an existing password. |

**Look and language.** The app is English only. It has two themes, Light and Dark. The clinic's **logo** and **brand accent colour** are both set in *Settings* (admin), in the card *Branding: pictures and colour*; the accent is the field *Brand colour*. The logo appears on the menu, the login page and every printed bill and receipt.

---

## 4. Roles

**Users and Employees are the same people, two records.** A *user* is a login (with a role). An *employee* is on the staff list, which attendance and salary use.
Creating a user adds them to Employees by default (switch off for someone not on your payroll); an employee can be linked to a login; and on the Employees page
**Add them to Employees** pulls in every login that is not listed yet. Housekeeping staff can be employees with no login.

| | Admin | Receptionist | Doctor |
| --- | :-: | :-: | :-: |
| Dashboard | ✔ | ✔ | ✔ |
| Patients: view / register / edit | ✔ ✔ ✔ | ✔ ✔ ✔ | own patients only, view |
| Visits: view / record | ✔ | ✔ | own visits |
| Follow-ups: view / set / complete / reschedule | ✔ | ✔ | own patients |
| Appointments: view / book / confirm / check in | ✔ | ✔ | own appointments, view |
| Invoices: view / create | ✔ | ✔ | view (own patients) |
| Collect payments, "Collect Due" | ✔ | ✔ | ✘ |
| **Cancel invoice** (reason required) | ✔ | ✘ | ✘ |
| EMI plans: view / create / collect | ✔ | ✔ | view |
| **EMI reschedule, cancel, mark defaulted** | ✔ | ✘ | ✘ |
| Attendance: view / mark (today + 3 days back) | ✔ | ✔ | ✘ |
| **Attendance older than 3 days** | ✔ | ✘ | ✘ |
| **Employees, salary entries** | ✔ | ✘ | ✘ |
| **Masters** (departments, doctors, services) | ✔ | ✘ | ✘ |
| **Reports · Audit log · Settings · Users · Branches** | ✔ | ✘ | ✘ |
| **Doctor working hours and leave** | ✔ | ✘ | ✘ |
| Appointment calendar: view / book / drag to reschedule | ✔ ✔ ✔ | ✔ ✔ ✔ | own appointments, view only |
| Mark an appointment **Completed** | ✔ | ✔ | own appointments |
| Branches they can work in | all | those assigned | those assigned |

A doctor sees patients they have a visit with. Link a doctor's login to their profile under *Masters → Doctors*.
Buttons a user cannot use are hidden, **and** every route enforces the same rules on the server.

---

## 5. How the important things work

**Money.** Amounts are `decimal(12,2)`, never float. All arithmetic is done in integer paise, so there is no
floating-point drift. Every operation that moves money runs in a database transaction that locks the row
(`SELECT … FOR UPDATE`), so two desks can never double-collect or overpay. Payments and invoices are **never deleted**: an
invoice is cancelled with a reason, and any money already collected stays on record.

**Numbers** (`PAT-2026-00001`, `INV-2026-00001`, `RCP-2026-00001`, `EMI-2026-00001`) come from a locked per-type, per-year
counter. They are gap-free, never reused, and safe under concurrent requests. The prefix is configurable.

**Invoice maths** (`InvoiceCalculator`, mirrored exactly by the billing screen's JavaScript): line = qty × price − item
discount; GST per line; the bill-level discount (₹ or %, reason required, cannot exceed the subtotal) comes off the
subtotal and scales the GST in proportion; non-cash payments need a reference number.

**EMI plans.** Give *either* the number of months *or* the monthly amount; the other is calculated. ₹30,000 at ₹3,000 →
10 instalments. In months mode the last instalment absorbs rounding (₹10,000 / 3 → 3,333 + 3,333 + 3,334). The first
due date is the next occurrence of the due day on/after the start date (day 31 falls on the last day of short months);
max 60 months. A down payment is collected and receipted at creation. **Payments are flexible:** any amount up to the
balance is accepted, applied to the oldest unpaid instalment first with the excess carried forward. Paying the whole
balance is an early settlement. Admin can **reschedule** the remaining balance: the old schedule is kept as a snapshot,
paid instalments stay, and a part-paid one is closed at what was paid. A plan can be tied to an invoice, in which case
payments on the plan also settle the invoice, and the invoice is closed to direct payment while the plan is open.

**Follow-ups.** Scheduled → Completed / Missed / Cancelled / Rescheduled. *Complete & record visit* opens a pre-filled
visit and links it on save. *Reschedule* keeps the old record and links the new one.

**Audit log.** Every create / change / delete of invoices, payments, EMI plans, attendance and salary entries is written to
`activity_logs` with who, when, and old → new values, **in the same transaction** as the change itself. Cancel, default,
reschedule, etc. are their own events. The log is append-only; there is no edit or delete anywhere in the app.

**Reports** (admin): Daily Collection, Invoices, Outstanding Dues, EMI Plans, Follow-ups, Doctor-wise Revenue,
Attendance, Salary Payments, each with date-range filters, and each exportable to **Excel** (one sheet per table, real
numbers and dates) and **PDF**. The screen shows the first 500 rows per table; totals and exports always cover everything.

---

## 6. Project layout

```
app/
  Enums/            statuses, payment modes, roles
  Http/Controllers/ thin: validate (Form Request) → call a service → return a view
  Http/Requests/    ALL validation, with clear messages
  Models/           Eloquent models; Concerns/TracksUser (created_by/updated_by), Concerns/Auditable
  Policies/         record-level access (e.g. a doctor's own patients)
  Services/         business rules: InvoiceService, PaymentService, EmiService, EmiPaymentService,
                    EmiScheduleGenerator, FollowUpService, AttendanceService, NumberGenerator,
                    InvoiceCalculator, DashboardService, ActivityLogger,
                    PatientPaymentService (receive payment across bills), PatientTimeline
  Reports/          one small class per report + registry (see below)
  Exports/          the Excel workbook builder
  Console/Commands/ emi:mark-overdue, followups:mark-missed
database/seeders/   RolesAndPermissionsSeeder, AdminUserSeeder, DemoDataSeeder
public/{css,js}/    the app's own assets (no build step). css/app.css is the whole design system
                    (tokens → base → layout → components → screens)
resources/views/    Blade; partials/ holds shared pieces (field, select, status badges, empty state);
                    invoices/_form is the one bill form used by the full page and the patient-page slide-over
tests/              Feature/ + Unit/ (see section 6)
```

**Add a report:** create a class extending `App\Reports\AbstractReport` (return sections of columns and rows from
`run()`), then list it in `ReportRegistry`. The page, Excel and PDF exports come for free.

**Add an audited model:** `use Auditable;` on the model (and optionally override `auditLabel()` / `auditEvent()`), then
add an entry to `ActivityLog::TYPES` and the morph map in `AppServiceProvider`.

---

## 7. Tests

```bash
php artisan test                      # the whole suite (in-memory SQLite; never touches a real database)
php artisan test --filter=EmiTest     # one class
./vendor/bin/pint                     # code style
```

**1,344 tests, ~14,850 assertions** on SQLite (1,340 pass; 4 are MySQL-only tests that skip there). The same suite also passes on MySQL, which matters because SQLite ignores row locks, foreign keys added after table creation and MySQL collation. MySQL runs go **only through the gate** (`scripts/mysql-gate/`), which uses the limited `GATE_DB_*` login and throwaway databases named `zz_clinic_gate_*`:

```bash
DB=$(bash scripts/mysql-gate/gate.sh create mytry | tail -1)   # prints the new database name
bash scripts/mysql-gate/gate.sh migrate $DB                    # run the migrations on it
bash scripts/mysql-gate/gate.sh phpunit $DB                    # the whole suite on MySQL (slow: tens of minutes)
bash scripts/mysql-gate/gate.sh drop $DB                       # always drop it afterwards
```

Never point tests at `clinic_billing`. Details and the concurrency checks: `docs/transformation/MYSQL_GATE.md`, `docs/mysql-validation.md`. Tests marked MySQL-only (for example the organization foreign keys in `OrganizationForeignKeysTest`) are skipped on SQLite with a message saying so.

They cover, among others: invoice totals (item and bill discounts, GST, rounding); partial and
full payments; overpayment and double-payment protection; cancellation rules; EMI schedule generation and payment allocation; follow-up transitions and the nightly job; attendance
rules; every role's access; real DataTables search/sort on every list; every report and its Excel/PDF export; the audit trail; a seeded demo clinic checked rupee-by-rupee; the front-desk workflow; branches and appointments; clinic isolation (`TenancyTest`, `ClinicIsolationTest`); host separation; the marketing site; and the security headers.

The interface was also driven in a real browser (Chrome): a brand-new patient registered, billed and paid from the
patient page; a returning patient's dues received as one combined receipt; the bill panel on a phone; and every page checked
for sideways scrolling at 390px wide.

---

## Modules added in Phases 2-10

Each module plugs in through drop-in files (`docs/MODULE_CONTRACT.md`) and has its own document with tables, permissions, routes, commands, decisions and known limits. **Read the module's document before changing it.**

| Phase | Module | Where in the app | New permissions | Document |
| --- | --- | --- | --- | --- |
| 1 | Appointment calendar, doctor working hours and leave | Appointments > Calendar; Doctors > clock button | `schedules.manage` | Appointments section above |
| 2 | Dental: FDI tooth chart, treatment plans, clinical notes and files, billing from plans | Patient page > Dental; Clinical > Dental plans | `dental.view`, `dental.manage`, `dental.files` | `docs/phase-2-dental.md` |
| 3 | Financial analytics dashboard (9 charts, filters, 3 new reports) | Insights > Financial analytics | `reports.view` (admin) | `docs/phase-3-analytics.md` |
| 4 | Patient medical records: history, conditions, medications, notes, prescriptions, documents, timeline | Patient page > Medical record | `records.view`, `records.manage`, `prescriptions.manage`, `records.documents` | `docs/phase-4-records.md` |
| 5 | Inventory and consumables: items, suppliers, purchases, usage, adjustments, branch transfers, alerts, valuation | Inventory menu | `inventory.view`, `inventory.manage`, `inventory.adjust`, `suppliers.manage` | `docs/phase-5-inventory.md` |
| 6 | Expenses, approval, recurring expenses, profit and loss | Finance menu | `expenses.view`, `expenses.manage`, `expenses.approve`, `finance.pnl` | `docs/phase-6-expenses.md` |
| 7 | GST reports, CGST/SGST/IGST split, HSN/SAC, accountant exports | Insights > GST reports | `gst.view`, `gst.export` | `docs/phase-7-gst.md` |
| 8 | Payroll: salary structures, monthly runs, review/approve/pay, payslips | Team > Payroll | `payroll.view`, `payroll.manage`, `payroll.approve`, `payroll.pay`, `payroll.self` | `docs/phase-8-payroll.md` |
| 9 | ~~Languages: English, Tamil, Hindi~~ Removed: the app is English only (historical record) | none | none | none (historical) |
| 10 | REST API `/api/v1` (token login, patients, appointments, visits, invoices, payments, treatment plans, dashboard summary) | `routes/api.php` | `api.access` | `docs/phase-10-api.md`, `docs/api-v1.md` |
| 10 | Mobile layout improvements | all screens | none | `docs/phase-10-mobile.md` |

**Upgrading an existing installation to this version (in this order):**
1. Back up the database and `storage/app/private`.
2. `php artisan migrate --force` (19 additive migrations; none change existing data, one seeds default expense categories per clinic).
3. `php artisan db:seed --class=RolesAndPermissionsSeeder --force` (adds the permissions above; admin gets all, doctors and receptionists get the defaults each document describes. Custom roles need them granted by hand).
4. Make sure the scheduler cron runs (`* * * * * php artisan schedule:run`): a nightly job now also generates recurring expenses (`expenses:generate-recurring`, 00:20).
5. Optional `.env` keys: `API_TOKEN_TTL_DAYS`, `API_MAX_TOKENS_PER_USER`, `API_RATE_LIMIT`, `API_RATE_LIMIT_IP`, `API_LOGIN_ATTEMPTS`, `API_LOGIN_ATTEMPTS_IP`, `RECORDS_DISK`, `RECORDS_MAX_UPLOAD_KB`, `PAYROLL_LEAVE_IS_PAID`, `PAYROLL_UNMARKED_DAYS_PAID`. Clinical, expense and dental files live on the private disk: **include `storage/app/private` in backups.**
6. Open the GST page once the clinic's GSTIN is set (Settings), and fill HSN/SAC on services.
7. Languages: there is nothing to review. Tamil and Hindi were removed in the multi-specialty transformation and the app is English only. See `docs/DEPLOYMENT.md` before upgrading to that release.

**Things the owner must decide (the modules deliberately leave them open):**
- **Inventory purchases and expenses are not linked.** `expenses.source_type/source_id` exists for it, but nothing creates an expense from a purchase: pick one rule (the purchase is the expense, or stock is expensed when used) so dental materials are never counted twice.
- Salary payments are *not* expenses (the P&L shows them as a separate line): do not also enter salary as an expense.
- Accounting basis: the P&L headline is **cash basis** with accrual shown beside it; GST reports are **accrual by invoice date**. Both are stated on screen.
- PDFs (invoice, receipt, report, payslip, subscription) are always **English**, as is the whole app.

**Verification status:** the test suite runs on **SQLite**, which ignores row locks (`SELECT ... FOR UPDATE`). A MySQL validation was run against a local MySQL 26.7 server, including parallel-process checks of the locks in stock, payroll, billing, consultations and registration (`docs/mysql-validation.md`, `docs/transformation/MYSQL_GATE.md`). It has **not** been run on the production MySQL 8 version. Before go-live, repeat it there, following section 16 of `docs/DEPLOYMENT.md`.

## 8. Going live checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, a real `APP_URL`, HTTPS. The full checklist, with every environment variable, is in [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)
- [ ] `php artisan migrate --force`, then `php artisan db:seed --class=RolesAndPermissionsSeeder --force`, then `php artisan clinic:make-owner`, then set up the first clinic from Customers (production loads **no** demo data). When upgrading an existing install, also run `php artisan db:seed --class=RolesAndPermissionsSeeder --force` once so the new appointment, enquiry, branch and **doctor schedule (`schedules.manage`)** permissions exist; the migration makes all current data the *Main Branch* and gives every current login access to it
- [ ] Selling it? Set `SUPER_ADMIN_EMAIL`, decide `ALLOW_SIGNUP`, and see *Selling it to several clinics* above
- [ ] **Specialty review:** run `php artisan specialty:backfill-report`, then have the super admin review every clinic in `pending_review` at `/platform/specialty-review` before go-live
- [ ] Make `storage/` and `bootstrap/cache/` writable by the application user (`php artisan storage:link` is optional; the logo does not need it)
- [ ] `php artisan optimize` (config, route and view cache); re-run after every deploy
- [ ] The cron line from section 1
- [ ] **Daily database backups**, with a restore you have actually tested. This database *is* the clinic's books
- [ ] Fill in *Settings* (name, address, GSTIN, prefixes) **before** the first invoice, and create real staff under *Users*
- [ ] Delete or change the demo logins (or never load them)
- [ ] Set `SESSION_SECURE_COOKIE=true` when serving over HTTPS

**Offline use.** Bootstrap, jQuery, DataTables, Select2, SweetAlert2, Toastr, Chart.js, FullCalendar (the appointment calendar page only, `resources/views/appointments/calendar.blade.php`) and the fonts load from CDNs
(`resources/views/partials/assets-head.blade.php` and `assets-scripts.blade.php`). A clinic with an unreliable connection should download
those files into `public/vendor/` and point those two partials at them.

---

## 9. Known limits (by design)

- Not a full HMS: no pharmacy stock or lab orders.
- Cancelling an invoice that already has payments keeps those payments on record; refunds are handled outside the app.
- *Receive payment* covers unpaid bills only. Bills that belong to an open EMI plan are paid through the plan, and a saved bill
  cannot be edited (cancel it and make a new one), which is what keeps the books trustworthy.
- GST is calculated on each line (after the item discount), with the bill-level discount scaling it proportionally.
  There is no GST return / e-invoice integration.
- WhatsApp reminders are click-to-chat links (`wa.me`) that open WhatsApp with a ready message; nothing is sent automatically.
- Reports are admin-only because they include salary and revenue figures.

## 10. Troubleshooting

| Symptom | Fix |
| --- | --- |
| `SQLSTATE … Access denied` | Check `DB_USERNAME` / `DB_PASSWORD`; make sure the database exists |
| Logo does not show | Check that a logo was uploaded under Settings → Branding. The app serves the logo itself (`/brand/logo`), so `storage:link` is not needed |
| Pages unstyled / dropdowns do not work | The server cannot reach the CDNs (see *Offline use*) |
| "Overdue" / "Missed" statuses look stale | The cron line is missing; run `php artisan schedule:run` |
| PDF shows boxes instead of ₹ | Keep the bundled DejaVu font (`font-family` in `partials/doc-style.blade.php`) |
| `db:seed` asks "Are you sure?" | Production safety prompt: add `--force` |
| Changed a role / permission, no effect | `php artisan permission:cache-reset` |

## Patient portal and branding

- **Patient portal**: on a patient page staff press "Give portal access" (needs patients.manage). A password is generated and shown once, with a WhatsApp/copy message. The patient signs in at `/patient/login` with their UHID, must choose their own password, then sees only their own visits, treatment, bills and payments (never staff notes). Access can be reset or switched off any time; it is logged in the audit trail.
- **Look and branding:** the app has a Light and a Dark theme, one brand accent colour and the clinic logo. The extra staff themes and the old colour and font designer were removed in the multi-specialty transformation. `config/theme.php` and `ThemeService` no longer exist; `tests/Feature/TwoThemesTest.php` asserts that.
