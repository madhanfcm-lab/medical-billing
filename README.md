# Clinic Billing: how the whole system works, start to end

This is the one and only document of this project. It explains, in plain language, what the system is, who uses it,
how a clinic goes from "just signed up" to "patients are being seen, billed and paid", and how to install, run, test
and deploy it. The first readers are the clinic or product owner; the technical parts (setup, API, data model,
security, deployment) come after the story and are marked as such.

Everything below was checked against the code of this repository (branch `feature/phase-1-appointment-calendar`).
Where something could not be verified, or is not built, the text says so. Section **Q** is the honest list of limits.

## Table of contents

- [A. What this system is](#a-what-this-system-is)
- [B. The people and what each can do](#b-the-people-and-what-each-can-do)
- [C. Before you start](#c-before-you-start)
- [D. START TO END: THE COMPLETE FLOW](#d-start-to-end-the-complete-flow)
  - [Stage 1: the super admin creates a clinic (customer)](#stage-1-the-super-admin-creates-a-clinic-customer)
  - [Stage 2: the clinic admin signs in and sets the clinic up](#stage-2-the-clinic-admin-signs-in-and-sets-the-clinic-up)
  - [Stage 3: registering a patient](#stage-3-registering-a-patient)
  - [Stage 4: booking an appointment](#stage-4-booking-an-appointment)
  - [Stage 5: the visit](#stage-5-the-visit)
  - [Stage 6: billing](#stage-6-billing)
  - [Stage 7: taking payment](#stage-7-taking-payment)
  - [Stage 8: follow-ups and enquiries](#stage-8-follow-ups-and-enquiries)
  - [Stage 9: inventory and expenses](#stage-9-inventory-and-expenses)
  - [Stage 10: HR, attendance and payroll](#stage-10-hr-attendance-and-payroll)
  - [Stage 11: reports, dashboards and the audit log](#stage-11-reports-dashboards-and-the-audit-log)
  - [Stage 12: the patient portal](#stage-12-the-patient-portal)
  - [Stage 13: the platform side (subscriptions)](#stage-13-the-platform-side-subscriptions)
  - [Stage 14: the public side](#stage-14-the-public-side)
- [E. Money rules in one place](#e-money-rules-in-one-place)
- [F. How clinics stay separate](#f-how-clinics-stay-separate)
- [G. The Harya website](#g-the-harya-website)
- [H. Background jobs and emails](#h-background-jobs-and-emails)
- [I. The REST API in short](#i-the-rest-api-in-short)
- [J. Data model in plain words](#j-data-model-in-plain-words)
- [K. Security](#k-security)
- [L. Day-to-day cheat sheet](#l-day-to-day-cheat-sheet)
- [M. Troubleshooting](#m-troubleshooting)
- [N. Testing](#n-testing)
- [O. Deployment notes](#o-deployment-notes)
- [P. Glossary](#p-glossary)
- [Q. Known limits and not-yet-done items](#q-known-limits-and-not-yet-done-items)

---

## A. What this system is

**Clinic Billing** is a software product for small clinics (dental first, plus general medicine, physiotherapy, eye care,
dermatology and others). It is built for the front desk: register the patient, book and confirm the appointment, record
the visit, make the bill, take the payment, print the receipt, and later chase dues, instalments and follow-ups. Behind the
desk it also keeps stock, expenses, staff attendance and payroll, and gives the owner reports. It is sold as a service:
one installation serves many independent clinics ("customers"), and the software owner (the "super admin") manages them.
It is **not** a full hospital system: there is no pharmacy, lab-order or ward management, and there is no refund record
(see section Q). Currency is rupees, dates are shown as DD-MM-YYYY, and the clock is `Asia/Kolkata`.

There are **two separate projects** on disk:

```
 ~/Projects/ai/
 |
 +-- clinic-billing  (THIS repository: one Laravel 12 application, one MySQL database)
 |     |
 |     +-- "Coming soon" page ........ the bare address  /
 |     +-- Marketing site ............ features, pricing, Book a Demo   (its own host)
 |     +-- Patient portal ............ /patient/login
 |     +-- Clinic admin panel ........ staff sign-in  /<clinic>/login  (receptionist, doctor, clinic admin)
 |     +-- Super admin / platform .... /platform/...  (software owner: customers, subscriptions)
 |     +-- REST API v1 ............... /api/v1
 |     +-- Razorpay webhook .......... /webhooks/razorpay
 |
 +-- harya-website   (SEPARATE project: static public site of Harya Dental Care)
       no database, no login, no admin area, no CMS
       its ONLY link to the app: the "Patient Login" button -> the patient-login URL of clinic-billing
```

| Who | Uses | Where |
| --- | --- | --- |
| Software owner (super admin) | Platform panel | `clinic-billing`, `/platform/organizations` |
| Clinic admin, receptionist, doctor | Clinic admin panel (the staff app) | `clinic-billing`, `/<clinic>/login`, then `/dashboard` |
| Patient | Patient portal | `clinic-billing`, `/patient/login` |
| Website visitor | Harya Dental Care site; product marketing site | `harya-website`; `clinic-billing` marketing host |
| Other software (a mobile app, say) | REST API | `clinic-billing`, `/api/v1` |

The two projects share no code, no database and no deployment. This application serves **no** clinic website and has no
website editor; a clinic's public website is a separate project like `harya-website` (section G).

Technology in one line: Laravel 12, PHP 8.2 or newer, MySQL 8, Blade pages with Bootstrap 5, DataTables, Select2,
SweetAlert2, Toastr, Chart.js and FullCalendar loaded from public CDNs (there is no Node or npm build step), DomPDF for
PDFs, Maatwebsite Excel for exports, Spatie permissions for roles.

---

## B. The people and what each can do

There are three **staff roles** (Admin, Receptionist / Billing, Doctor), one **platform** login (super admin), and the
**patient** and **visitor** who are not staff. The tables below come straight from the permission seeders
(`database/seeders/RolesAndPermissionsSeeder.php` and `database/seeders/permissions/*.php`). Buttons a person may not use
are hidden, and every route also checks the same rule on the server.

### B1. Who is who

| Person | Is a... | Belongs to a clinic? | Signs in at |
| --- | --- | --- | --- |
| **Super admin** (platform owner) | login with the super-admin flag, created with `php artisan clinic:make-owner` | No | `/login` (admin host when host separation is on), lands on **Customers** |
| **Clinic admin** | staff login, role `admin` | Yes | `/<clinic>/login` |
| **Receptionist** | staff login, role `receptionist` (shown as "Receptionist / Billing") | Yes | `/<clinic>/login` |
| **Doctor** | staff login, role `doctor`, linked to a doctor profile | Yes | `/<clinic>/login` |
| **Patient** | a portal account of one patient, signs in with the UHID | Yes (their clinic) | `/patient/login` (under the clinic's address when known) |
| **Website visitor** | nobody; sees public pages only | No | none |

### B2. What each staff role can do

"Own" for a doctor means: only patients the doctor has a visit with, and only their own visits and appointments. A doctor
login must be linked to a doctor profile (**Doctors** page) or it sees no patients.

| Area | Admin | Receptionist | Doctor |
| --- | :-: | :-: | :-: |
| **Dashboard** | yes | yes | yes |
| **Patients**: view | yes | yes | own only |
| **Patients**: register / edit | yes | yes | no |
| **Appointments** and **Calendar**: view | yes | yes | own only |
| Book, move, confirm, cancel, no-show, check in | yes | yes | no |
| Mark an appointment **Completed** | yes | yes | own appointments |
| Doctor working hours and leave | yes | no | no |
| **Enquiries**: view, log, contact, close, book | yes | yes | no |
| **Visits**: view | yes | yes | own only |
| Visits: record / edit | yes | yes | own only |
| **Bills**: view | yes | yes | view, own patients |
| Bills: create | yes | yes | no |
| Bills: **cancel** (reason required) | yes | no | no |
| **Receipts**; take payments; **Receive payment** | yes | yes | no |
| **EMI Plans** / **EMI Dues**: view | yes | yes | view |
| EMI: create and collect an instalment | yes | yes | no |
| EMI: reschedule, cancel, mark defaulted, reactivate | yes | no | no |
| **Follow-ups**: view | yes | yes | own patients |
| Follow-ups: set, contact, complete, reschedule, cancel | yes | yes | yes |
| **Attendance**: view and mark (today and 3 days back) | yes | yes | no |
| Attendance older than 3 days | yes | no | no |
| **Employees**, **Salary** (manual salary payments) | yes | no | no |
| **Payroll**, **Salary structures** (generate, review, approve, pay) | yes | no | no |
| **My payslips** (own approved payslips only) | yes | yes | yes |
| **Reports**, **Financial analytics**, **GST reports** | yes | no | no |
| **Audit log** | yes | no | no |
| **Departments**, **Doctors**, **Services** | yes | no | no |
| **Branches**, **Settings**, **Subscription**, **Users**, **Specialties** | yes | no | no |
| Dental chart and plans: view | yes | yes | own patients |
| Dental: add findings, plans, notes, files | yes | no | own patients |
| **Medical record** (history, conditions, medications, notes, prescriptions, documents) | yes | no | own patients |
| Consultation forms and **Therapy plans** | yes | no | own visits |
| **Inventory**: view (stock, items, alerts, purchases, returns, transfers, movements, valuation) | yes | yes | yes |
| Inventory: items, categories, purchases, returns, usage, transfers | yes | yes | no |
| Inventory: **Adjust stock**, reverse a usage, **Stock settings** | yes | no | no |
| Inventory: **Suppliers** | yes | no | no |
| **Expenses**, **Recurring expenses**, **Expense categories**, **Profit & Loss** | yes | no | no |
| REST API token login | yes | yes | yes |

Things to know about this table:

- A receptionist sees a patient's allergy, blood group and emergency contact (they come with patient view), but not the
  medical record, prescriptions or documents. A receptionist **can** open a visit, and a visit holds the complaint,
  diagnosis, treatment and notes, so the desk can read those (listed in section Q).
- A doctor cannot make bills or take money. Completed dental work shows as "ready to bill" for the desk.
- A clinic can give a role extra permissions from the database (they are plain Spatie rows). Re-running the roles seeder
  resets the three built-in roles to the defaults above.
- Menus are built from these permissions, so each person sees only their own menu.

### B3. Super admin

| Can | Cannot |
| --- | --- |
| See every customer, create a clinic, change its branch limit, price, trial, paid-until, grace days, notes | Open a clinic's patients, bills or reports directly (the staff area redirects a super admin back to the platform panel) |
| Suspend and re-activate a clinic; reset the clinic admin's password | Use the REST API (the API refuses this login) |
| Record or undo (latest only) a subscription payment; see invoices | |
| Review and set each clinic's specialties (`/platform/specialty-review`) | |
| See demo requests; see the **Activity** log of everything done to customers | |
| **Sign in as this clinic** (support mode, logged and bannered) | |

The platform menu has four items: **Customers**, **Payments received**, **Activity**, **Demo requests**.

### B4. Patient and visitor

| Person | Can | Cannot |
| --- | --- | --- |
| **Patient** | See their own amount due, next appointment, follow-up, visits (reason, diagnosis, treatment), bills and payments; change their own password | See anyone else's data; see staff notes; book, pay or edit anything |
| **Website visitor** | Read public pages; on the marketing host, send a **Book a demo** request | Sign in anywhere |

---

## C. Before you start

This section is for whoever installs the system (technical).

### C1. What you need

| Need | Version / note |
| --- | --- |
| PHP | 8.2 or newer (`composer.json` requires `^8.2`; this machine runs 8.4). Extensions: `pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`, `xml` |
| Composer | 2.x |
| MySQL | 8 (the project targets MySQL 8; the last verification ran on a local MySQL server, see section N) |
| Laravel | 12 (locked at 12.73.0 in `composer.lock`) |
| Main packages (locked) | spatie/laravel-permission 8.3.0, maatwebsite/excel 4.0.4, barryvdh/laravel-dompdf 3.1.2, laravel/breeze (sign-in pages only) |
| Internet | The pages load Bootstrap, jQuery, DataTables, Select2, SweetAlert2, Toastr, Chart.js, FullCalendar and fonts from CDNs. A server with no internet needs them vendored locally |
| Node / npm | Not needed |

### C2. One-time setup, in order

Run every command from the project folder `~/Projects/ai/clinic-billing` (see M4 if you get "Could not open
input file: artisan").

1. Get the code and install packages.
   ```bash
   cd ~/Projects/ai/clinic-billing
   composer install
   ```
2. Create your settings file and the application key.
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
3. Create the database (as a MySQL administrator). Always give the character set and collation explicitly.
   ```bash
   mysql -u <admin user> -p -e "CREATE DATABASE clinic_billing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   ```
4. Create the MySQL logins (section C4), then put the application login into `.env` (section C3).
5. Create the tables.
   ```bash
   php artisan migrate
   ```
   (67 migration files. In production add `--force`; locally, if it asks "Are you sure?", you are in production mode.)
6. Create the roles and permissions. This creates no demo data and no logins.
   ```bash
   php artisan db:seed --class=RolesAndPermissionsSeeder
   ```
7. Create the platform owner login. It asks for a password at a hidden prompt (press Enter to have one generated and
   shown once). Do not use `--password=...`: it stays in your shell history.
   ```bash
   php artisan clinic:make-owner <your email>
   ```
8. Optional: demo data (never in production). It builds a believable demo clinic through the real services, so
   numbers, receipts and audit entries are genuine. It has built-in demo logins (see `database/seeders/DemoDataSeeder.php`;
   their passwords are deliberately not repeated here).
   ```bash
   php artisan db:seed --class=DemoDataSeeder
   ```
9. Start the server on a port, and in a **second terminal** start the scheduler (section H).
   ```bash
   php artisan serve --port=8002          # open http://127.0.0.1:8002
   php artisan schedule:work              # keeps running; runs the nightly jobs when due
   ```

`composer setup` does steps 1, 2 (if `.env` is missing), 5, a full `db:seed` (roles, plus a clinic admin only if
`ADMIN_EMAIL` is set) and `storage:link`. `composer demo` runs `migrate:fresh --seed`, which **drops every table first**:
never run it on a database that holds data.

**Important: after you change `.env`, stop the server (Ctrl+C) and start it again.** `php artisan serve` reads `.env`
once when it starts, so a running server keeps using the old values (see M1).

### C3. The `.env` keys (names only, never put secrets in documents)

| Key | Meaning |
| --- | --- |
| `APP_NAME`, `APP_ENV`, `APP_DEBUG`, `APP_URL` | Name; `local` or `production`; debug pages on or off (off in production); the real address |
| `APP_KEY` | Created by `key:generate`. Secret. Never change it on a system that has data |
| `APP_TIMEZONE` | `Asia/Kolkata`. All "today" logic and the scheduled times use it |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | The MySQL connection. `.env.example` suggests the database `clinic_billing` and the user `clinic_billing_app` |
| `GATE_DB_USERNAME`, `GATE_DB_PASSWORD` | Test tooling only (section N): a login limited to databases named `zz_clinic_gate_*`. The application never reads these |
| `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_SECURE_COOKIE` | Sessions are stored in the database; 120 minutes by default; set the secure flag to true on HTTPS |
| `QUEUE_CONNECTION`, `CACHE_STORE` | `database` for both; the system queues no work today (section H) |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Mail. `log` (default) writes mails to the log instead of sending |
| `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` | Optional: a first clinic admin created by `db:seed` only when `ADMIN_EMAIL` is set |
| `SUPER_ADMIN_EMAIL`, `SUPER_ADMIN_PASSWORD` | Optional alternative to `clinic:make-owner` (seeder path) |
| `ALLOW_SIGNUP`, `DEFAULT_BRANCH_LIMIT`, `TRIAL_DAYS` | Clinics may sign themselves up at `/start` (off by default); branches a new clinic starts with (1); trial length (14 days) |
| `PRICE_PER_BRANCH`, `SUPPORT_CONTACT`, `PLATFORM_NAME`, `PLATFORM_ADDRESS`, `PLATFORM_GSTIN`, `PLATFORM_GST_PERCENT`, `PAYMENT_INSTRUCTIONS` | Your price and your company details printed on subscription invoices |
| `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET` | Online subscription payments. Blank hides the "Pay online" buttons |
| `HOST_SEPARATION`, `HOST_MARKETING`, `HOST_APP`, `HOST_ADMIN`, `BASE_DOMAIN`, `PATH_SITES` | Which address serves which part (section Stage 14). Bare host names, no scheme or port |
| `REQUIRE_EMAIL_VERIFICATION` | Self-signed-up clinics must confirm their e-mail |
| `PRODUCT_*` | Name, tagline, contact details and social links shown on the marketing site. Blank values are simply not shown |
| `SECURITY_HEADERS`, `SECURITY_CSP`, `SECURITY_CSP_REPORT_ONLY`, `SECURITY_HSTS` | Browser security headers (section K) |
| Optional, not in `.env.example` | `API_TOKEN_TTL_DAYS`, `API_MAX_TOKENS_PER_USER`, `API_RATE_LIMIT`, `API_RATE_LIMIT_IP`, `API_LOGIN_ATTEMPTS`, `API_LOGIN_ATTEMPTS_IP` (section I); `RECORDS_DISK`, `RECORDS_MAX_UPLOAD_KB` (clinical files); `PAYROLL_LEAVE_IS_PAID`, `PAYROLL_UNMARKED_DAYS_PAID` (section Stage 10) |

### C4. The MySQL logins: two different users, never root for the app

Use **separate, limited logins** and keep passwords only in your own `.env` (never committed, never in documents).

| Login | Where it is set | May do | Used by |
| --- | --- | --- | --- |
| **Application user** (for example `clinic_billing_app`) | `DB_USERNAME` / `DB_PASSWORD` | Everything, but only inside the `clinic_billing` database | The running application |
| **Test-tool login** | `GATE_DB_USERNAME` / `GATE_DB_PASSWORD` | Create and drop only databases named `zz_clinic_gate_*` | `scripts/mysql-gate/` (MySQL test runs). It cannot touch `clinic_billing` |

Create the application user once, as a MySQL administrator (replace the placeholders; use the host that `DB_HOST` uses,
because MySQL treats `localhost` and `127.0.0.1` as different accounts):

```sql
CREATE USER 'clinic_billing_app'@'127.0.0.1' IDENTIFIED BY '<your password>';
GRANT ALL PRIVILEGES ON clinic_billing.* TO 'clinic_billing_app'@'127.0.0.1';
```

For a quick **local trial** only, you may point `DB_USERNAME` at a MySQL administrator login you already have. Do not do
that on a server. The database is the clinic's books; give it its own limited user.

---

## D. START TO END: THE COMPLETE FLOW

This is the heart of the document. It follows one clinic from the day the owner creates it to the day patients pay,
return and are chased for dues. Each stage says **who** does it, **where** (menu name and URL path), **what happens** and
**what the system records**.

### The whole journey on one page

```
 SOFTWARE OWNER (super admin)                CLINIC                                   PATIENT
 ---------------------------                 ------                                   -------
 1. Create the clinic  --------------->  2. Clinic admin signs in, sets up
    (trial, branch limit)                    (branch, doctors, staff, services,
                                              prices, settings)
                                                   |
                                        3. Register patient (UHID)
                                                   |
                                        4. Book appointment  -> confirm  ------>  (WhatsApp / phone)
                                                   |
                                        5. Patient arrives: check-in = visit opens
                                           (complaint, diagnosis, treatment,
                                            dental / consultation / records)
                                                   |
                                        6. Bill (invoice INV-...)
                                                   |
                                        7. Payment (receipt RCP-...)  or  EMI plan (EMI-...)
                                                   |
                                        8. Follow-up / enquiries  --------------->  comes back
                                                   |
                                        9. Inventory + expenses     10. Staff: attendance, payroll
                                                   |
                                       11. Reports, dashboards, audit log
                                                   |
                                       12. Portal access  ------------------------>  patient sees visits and bills
 13. Subscription: trial -> paid -> grace -> read-only (money from the clinic to the owner)
 14. Public side: Coming soon page, marketing site, /<clinic> -> sign-in
```

### Stage 1: the super admin creates a clinic (customer)

| | |
| --- | --- |
| **Who** | Super admin |
| **Where** | Sign in at `/login`, land on **Customers** (`/platform/organizations`), press **New customer** (`/platform/organizations/create`) |
| **Needs first** | The platform login from `php artisan clinic:make-owner` (section C2) |

Steps:

1. Sign in with the platform email and password. You land on **Customers**. (A fresh install also shows one placeholder
   clinic named "My Clinic" marked **Setup pending**; use **Set up this clinic** on it to turn it into your first real
   clinic. A placeholder does not count as a customer, and any real record added to it makes it permanent, so do not test in it.)
2. Press **New customer** and fill in: clinic name, the admin's name, e-mail and mobile (10 digits, starting 6 to 9), an
   optional password (if left blank a temporary one is generated), the clinic's web address name (becomes `/<clinic>`),
   an optional first specialty, **branches they pay for**, and **trial days**.
3. Save. The screen shows a ready-to-send hand-over message (clinic name, sign-in e-mail, password) that you copy or send by
   WhatsApp. The password is shown once.

What the system creates and records:

- The **organization** (the clinic) with `max_branches` (the "branches they pay for", default `DEFAULT_BRANCH_LIMIT`, 1) and
  a **trial end date** = today plus the trial days you typed (the form pre-fills `TRIAL_DAYS`, 14). Trial days left blank
  or 0 means no trial: a clinic with no trial and no payment on record is **never restricted** (state "No limit").
- One branch named **Main Branch** (code `MAIN`).
- The **clinic admin** login (role Admin, attached to that branch).
- The clinic's name and phone in its Settings; if you chose a specialty, its starting departments, services (with starting
  fees), inventory categories and expense categories are copied in (they create no patients or bills).
- A line in **Activity** (`platform_activity` table): "Customer ... created", with the branch limit and trial days.

Later on the customer page (`/platform/organizations/{id}/edit`): change branches paid for, price per branch per month,
trial end, paid-until, grace days (0 to 90, default 7), notes, switch the clinic off (**suspend**) or on, **Reset admin
password**, **Record a payment**, **Sign in as this clinic**. Every change is written to **Activity** with before and
after values. Details of subscriptions are in Stage 13.

A clinic may also sign itself up at `/start` when `ALLOW_SIGNUP=true` (limited to 6 attempts a minute); it then gets an
organization, a Main Branch, an admin login and a trial, exactly as above.

### Stage 2: the clinic admin signs in and sets the clinic up

| | |
| --- | --- |
| **Who** | Clinic admin |
| **Where** | `/<clinic>/login` (for example `/harya/login`), then `/dashboard` |

Sign-in rules: e-mail and password; 5 wrong attempts per e-mail and address, or 20 per address, lock sign-in for a while;
a deactivated person or a suspended clinic is signed out and told why. A login of another clinic cannot sign in at this clinic's
address.

The **Dashboard** shows a **setup guide** (for the admin, until everything is done) with six items:

| Guide item | Menu | What to do |
| --- | --- | --- |
| Branch details | **Branches** | Add the address and phone of the branch (they print on bills and receipts). Admin can add more branches up to the "branches they pay for" limit; a switched-off branch is free |
| Doctors | **Doctors** | Add doctors: name, department, specialization, phone, qualifications, **consultation fee**, and link the doctor's own login (needed for the "own patients" rules). Press the clock button for **working hours** |
| Employees | **Employees** | Add staff for attendance and payroll (a login is optional; cleaners may have none) |
| Services and fees | **Services** | Check the starting services and set your own prices; GST % and HSN/SAC per service (optional) |
| Inventory categories | **Inventory > Categories** | Group stock |
| Billing settings | **Settings** | Clinic address, phone, GSTIN (15 characters, checked), invoice, receipt and patient-ID prefixes, invoice footer, logo, login-page picture, brand colour |

Also in this stage:

- **Users** (`/users`): create staff logins (name, e-mail, role Admin / Receptionist / Doctor, branches the person may work
  in, password with at least 8 characters including letters and numbers). Creating a login also adds the person to
  **Employees** by default. The admin resets a forgotten staff password here (there is no e-mail reset), and can switch a login off.
- **Departments** and **Services**: the price list used on every bill.
- **Doctor working hours** (**Doctors**, clock button, `/doctors/{id}/schedule`): per doctor and branch, working days, start
  and end time, optional break, slot length (5, 10, 15, 20, 30, 45 or 60 minutes), plus **leave and blocked time**. Saving hours
  never moves existing appointments; it tells you how many upcoming ones no longer fit. A doctor with no hours set anywhere has no restriction;
  once a doctor has hours, a branch where they have none refuses bookings ("no working hours at this branch").
- **Specialties** (**Setup > Specialties**, `/settings/specialties`): read-only for the clinic; to add or remove a
  specialty the clinic contacts support (the super admin changes it).
- **Branch switcher**: people with more than one branch get a switcher in the top bar; admins can also choose **All
  branches** for a combined view (new records made there go to the person's first branch).
- Changing a prefix in **Settings** affects only new numbers.

### Stage 3: registering a patient

| | |
| --- | --- |
| **Who** | Receptionist or admin |
| **Where** | Top-bar search (press `/`) or **Front desk > Patients** (`/patients`); form at `/patients/create` |

Steps:

1. Search first, by name or mobile number.
2. Not found? The search offers **Register ... as a new patient** and carries over what you typed.
3. Fill in **name, gender and mobile** (a valid 10-digit Indian mobile starting 6 to 9). Date of birth, alternate phone,
   e-mail, address, state, blood group, allergies and emergency contact are optional.
4. Press **Register & start bill**: the patient page opens with the bill panel ready.

What the system records:

- A **UHID** (patient ID) such as `PAT-2026-00001` (prefix from **Settings**, then the year, then a number that never
  repeats inside the clinic).
- **Duplicate check:** a mobile number alone is not a duplicate (families share numbers). The **same mobile number and the same
  name** in the same branch is refused, with the existing patient's UHID shown.
- The patient belongs to the branch where they were registered, and only that branch sees them. Patient changes go to the audit log
  (allergies and blood group are masked: only "changed" is stored).

### Stage 4: booking an appointment

| | |
| --- | --- |
| **Who** | Receptionist or admin (doctors view their own) |
| **Where** | **Front desk > Appointments** (`/appointments`, tabs Today, Upcoming, Needs confirmation, All) and **Front desk > Calendar** (`/appointments/calendar`); also **More > Book appointment** on a patient page |

```
  Awaiting confirmation --confirm--> Confirmed --arrived--> Arrived --complete--> Completed
        |   ^                            |                     (visit opens here)
        |   +---- day/time/doctor changed|
        +--cancel--> Cancelled   +--no-show--> No-show   (cancel needs a reason; no-show only once the time has passed)
```

Steps:

1. Choose the patient (or, in the calendar pop-up, **Not registered yet? Add new patient**: the patient and the
   appointment are saved together or not at all), doctor, date, time, length (10, 15, 20, 30, 45, 60 or 90 minutes), type
   (Consultation, Follow-up, Treatment, Check-up, Emergency; optional) and reason.
2. Save. The appointment starts as **Awaiting confirmation** and gets a booking number such as `APT-2026-00001`.
3. Ring or message the patient. The **WhatsApp** button opens WhatsApp with a ready message (a click-to-chat link; nothing is
   sent automatically). Press **Confirm** and record how they confirmed (phone, WhatsApp, SMS, in person).
4. **Needs confirmation** is the list to work through each morning.

Rules the system enforces (they are the same on the list, the calendar and drag-and-drop):

- The date cannot be in the past, and a time that has already passed today is refused. An appointment must end on the
  same day.
- If the doctor has working hours, a booking outside them, in the break, on a day off or in leave is refused. The
  **Book anyway** tick overrides only a double booking, never working hours.
- A doctor cannot be booked twice at the same time, across all branches (the message names the patient, or "a patient at
  another branch").
- The doctor is locked while the booking is saved, so two desks cannot take the same slot at the same moment.
- Changing the day, time or doctor of a **Confirmed** appointment sends it back to **Awaiting confirmation**.
- **Arrived** (check-in) works only on the appointment's own day: it opens **today's visit** with the same doctor and
  reason and links the two (Stage 5). **Completed** is only possible after Arrived, by the front desk or by the doctor the
  appointment is with.
- A printable **slip** is available for the patient.

The **Calendar** has Day, Week, Month and Agenda views with filters (doctor, status, type, date, branch). Click an empty time
to book it (the pop-up fills in day, time and doctor and offers that doctor's free times); drag an appointment to move it
(same rules; if the doctor is busy you are asked whether to move it anyway). Colours show the status. A **Booking
requests** panel beside the calendar lists open enquiries, each with a **Book** button (Stage 8). The calendar grid shows
**07:00 to 22:00** only (see M3).

Every booking, move, confirmation, cancellation, arrival, completion and no-show is audited. An internal event is also fired
after each change, but **nothing listens to it yet**: no automatic reminders exist.

### Stage 5: the visit

| | |
| --- | --- |
| **Who** | Receptionist or admin create and edit visits; a doctor works on their own visits |
| **Where** | **Front desk > Visits** (`/visits`); a visit opens at `/visits/{id}`; created by check-in, by **More > Record visit** on the patient page, or from a bill |

What happens:

1. **Check-in** (Arrived on an appointment) creates the visit automatically: today's date, the appointment's doctor, and the
   appointment's reason as the chief complaint. Without an appointment, use **More > Record visit**.
2. The visit holds: visit date (not in the future), doctor, **chief complaint** (required), diagnosis, treatment given,
   notes. A doctor edits only their own visits.
3. The visit page lists the bills made for it and, for each specialty the clinic has enabled, a **consultation** row.

Specialty modules (each appears only if the clinic has that specialty enabled; otherwise the address answers 404):

| Module | Where | What it does | Who |
| --- | --- | --- | --- |
| **Dental** | Patient page > **Dental**; **Clinical > Dental plans** (`/dental/plans`) | FDI tooth chart (permanent and primary teeth). Findings are an append-only history (a mistake is voided, never deleted). Treatment plans with procedures, priority and price; notes; files (X-ray, photos, consent records). Approved procedures are billed as one new invoice | Doctors and admin manage; receptionist can view the chart and plans but not the files |
| **Consultations** | Visit page > consultation row (`/visits/{visit}/consultations/{specialty}`) | Structured forms for General Medicine (vitals with BMI, history, examination, diagnosis, advice, follow-up date), Physiotherapy, Eye care (with spectacle prescription print), Dermatology; basic forms for ENT, Orthopaedics, Paediatrics, Gynaecology, Custom. Save as draft, then final (locked; admin or the finalizer can reopen). Print and PDF | Doctors (own visits) and admin |
| **Therapy plans** | **Clinical > Therapy plans** (Physiotherapy clinics) | A plan with planned sessions, and a session log with pain before and after (0 to 10) | Doctors and admin |
| **Medical record** | Patient page > **Medical record** (`/patients/{id}/records`) | History, conditions, medications, clinical notes, **prescriptions** (printable), documents (PDF, JPG, PNG or WebP up to 10 MB), timeline | Doctors and admin. The receptionist gets none of these |

Who may read the documents: only someone with the documents permission (admin and doctors by default), only for patients they
can see (a doctor: patients they treated). Files live on a private disk and are served only through a checked route, never
by a public link. A note, prescription or document can be edited or removed only by its author or an admin; "removed"
records are soft-deleted, not erased.

What the system records: the visit, and audit entries (clinical free text is never copied into the audit trail, only that it changed).

### Stage 6: billing

| | |
| --- | --- |
| **Who** | Receptionist or admin |
| **Where** | Patient page > **New bill** (slide-over); or **Front desk > Bills** (`/invoices`, new bill at `/invoices/create`) |

Steps:

1. Choose the patient and the doctor. Choosing a doctor adds their consultation fee as the first line (you may change or
   remove it, for example for a free follow-up).
2. Add services (the price fills in). Each line has quantity, unit price, optional line discount and GST %. The line shows the
   standard price; if you change it, the bill remembers the standard price.
3. A service not in the list can be added on the spot (**Add "..." as a new service**) by anyone who can bill.
4. Optional bill-level **discount** (amount or percent). A **reason is required**.
5. Optional **Paying now** (or **Pay full**), with the mode; **Save bill**. *Also record today's visit* is on by default when
   the patient has no visit today.

What the system records:

- An invoice number such as `INV-2026-00001`; the totals; a status **Unpaid**, **Partially Paid**, **Paid** or **Cancelled**
  (a zero-value bill is saved as Paid); the visit link; the patient's state code at that moment (for GST); each line's
  standard price and HSN/SAC.
- If you paid now, a receipt is created in the same step (Stage 7).
- Rules on the screen: invoice date cannot be in the future (older dates are allowed, see section E); discount cannot
  exceed the subtotal; discount percent cannot exceed 100; at most 50 lines.

Money maths (identical on screen and in the server):

```
 line   = quantity x unit price - line discount
 GST    = line x GST%                                   (per line, rounded to the paisa)
 bill   = sum of lines - bill discount
 tax    = sum of line GST, scaled in proportion to the bill discount
 total  = sum of lines - bill discount + tax
```

**What can and cannot be edited.** A saved bill is **never edited** and never deleted. To fix a mistake, **cancel** it and
make a new one.

- **Cancel invoice** is for the admin only, with a reason of at least 5 characters. It sets the balance to zero.
  It is refused if the bill is already cancelled or has an **open EMI plan** (cancel the plan first).
- Cancelling does **not** return money. Payments already taken stay on record; refunds are handled outside the system
  (section E and Q).
- A bill made from a dental treatment plan is a new invoice; cancelling it frees those procedures to be billed again.
- Print the bill, or download the PDF; the printout has the clinic header, the GST breakdown per HSN/SAC and rate, and the
  footer text from **Settings**.

### Stage 7: taking payment

| | |
| --- | --- |
| **Who** | Receptionist or admin |
| **Where** | Patient page > **Receive payment**; on a bill (`/invoices/{id}`) **Record payment**; **Front desk > Receipts** (`/payments`); **Instalments > EMI Plans** and **EMI Dues** |

**A. Pay one bill, or several at once**

1. On the patient page press **Receive payment**. The patient's open bills are listed (oldest first).
2. Type the amount received, choose the mode (**Cash, UPI, Card, Bank transfer, Cheque**), a payment date (not in the future),
   and a reference number for every mode except cash.
3. The amount is applied to the **oldest unpaid bill first**, then the next. You see the split before confirming.
4. Print the receipt. A payment that covered several bills prints as **one combined receipt** with one row per bill.

What the system records: a payment row per bill touched, each with its own **receipt number** (`RCP-2026-00001` style), the
balance after payment, who and when. The bill moves to Partially Paid or Paid. Rules: the amount must be more than zero and
cannot exceed the balance (or the total due); a cancelled bill, or a bill that is on an open EMI plan, accepts no
direct payment. Two desks cannot double-collect: the bill row is locked while the payment is saved.

**B. EMI (instalment) plans**

A plan is a payment schedule for a big treatment (for example braces of 30,000 at 3,000 a month). It can stand alone or split
one existing unpaid bill (pick the bill on the form). Menu: **Instalments > EMI Plans** (`/emi-plans`) and **EMI Dues**
(`/emi-dues`); create from **More > New EMI plan** on the patient page.

1. **Create:** treatment name, total, optional **down payment** (must be less than the total; it is collected and receipted
   straight away), then give **either** the number of months **or** the monthly amount (the other is calculated), a start
   date and a due day (1 to 31; day 31 falls on the last day of short months). Maximum 60 months. In months mode the last
   instalment absorbs the rounding (10,000 / 3 = 3,333 + 3,333 + 3,334). A plan number `EMI-2026-00001` is issued.
2. **Pay an instalment:** **Collect** on the plan. Any amount up to the plan balance is accepted; it goes to the oldest
   unpaid instalment first, and any excess flows to the next. Paying the full balance is an early settlement and closes the
   plan (status Completed). A payment is a normal receipt of type EMI.
3. **Overdue:** an instalment past its due date is **Overdue**. A nightly job flags them (Stage 8, section H); lists and
   the dashboard also work it out live, so nothing is wrong if a night is missed. Instalment statuses: Pending, Partially
   Paid, Paid, Overdue.
4. **Reschedule** (admin only; a reason of at least 5 characters): the remaining balance gets a new schedule. Paid
   instalments stay, a part-paid one is closed at what was paid, the old schedule is saved as a snapshot (**Reschedule
   history**), the plan goes back to Active.
5. **Cancel**, **Mark defaulted**, **Reactivate** (a defaulted plan): admin only; cancel needs a reason.
6. A plan tied to a bill: payments on the plan also settle the bill, and the bill is closed to direct payment while the plan
   is open. Plan statuses: Active, Completed, Defaulted, Cancelled.

### Stage 8: follow-ups and enquiries

| | |
| --- | --- |
| **Who** | Receptionist, admin; doctors for follow-ups |
| **Where** | **Front desk > Follow-ups** (`/follow-ups`) and **Front desk > Enquiries** (`/enquiries`, with a count of new ones in the menu and on the dashboard) |

**Follow-ups** (a reminder to call a patient back):

- Create from **More > Set follow-up** on the patient page, or from a consultation's follow-up date. Fields: patient,
  doctor, date, optional time, reason, notes.
- Statuses: **Scheduled**, **Completed**, **Missed**, **Cancelled**, **Rescheduled**. Only a Scheduled follow-up can be
  changed.
- **Contact** logs a call (phone, WhatsApp, SMS, in person) with a note and time into the follow-up's notes.
- **Complete & record visit** opens a pre-filled visit and links it when saved; booking an appointment from a follow-up
  completes it.
- **Reschedule** keeps the old record (status Rescheduled) and creates a new Scheduled one linked to it.
- **Missed follow-ups job:** every night at 00:15 any Scheduled follow-up dated before today becomes **Missed**.

**Enquiries** (phone calls, WhatsApp, walk-ins that are not patients yet):

1. Press **Log an enquiry**: name, mobile, optional e-mail, treatment, preferred date and time window (Morning, Afternoon,
   Evening), message. A duplicate with the same mobile and name within 10 minutes is the same enquiry.
2. Statuses: **New** -> **Contacted** (with a note) -> **Appointment booked**, or **Closed** (reason required; a closed one
   can be re-opened).
3. **Book** converts it: the person becomes a patient of the branch (matched on mobile and name, so a family sharing a number
   stays separate; a new patient is created with gender "other" and can be corrected) and the appointment form opens with
   treatment, date and time filled in. Saving the appointment marks the enquiry **Appointment booked**.
4. Nobody becomes a patient, and no doctor slot is taken, until staff have spoken to them.

### Stage 9: inventory and expenses

| | |
| --- | --- |
| **Who** | Inventory: receptionist and admin work with it, doctors view; Expenses: admin only |
| **Where** | Menu group **Inventory** (`/inventory/...`) and group **Finance** (`/expenses/...`) |

**Inventory** (consumables such as dental materials; not a pharmacy):

| Step | Menu | What happens |
| --- | --- | --- |
| 1. Set up | **Categories**, **Suppliers** (admin), **Items** | An item has a name, SKU, unit, category, minimum stock, cost price, and two switches: *track batches* and *track expiry* (stock is then split into lots) |
| 2. Buy | **Purchases** | A purchase is **Ordered**; **Mark received** puts the goods into stock (batch number and expiry per line, if tracked); or receive at once. Number such as `PUR-2026-00001`. An Ordered purchase can be cancelled with a reason; a **Received** one cannot (correct it with an adjustment) |
| 3. Use | **Record usage** | Stock is taken from the earliest-expiry lot first; expired lots are never used. Negative stock is refused unless **Stock settings** allows it |
| 4. Correct | **Adjust stock** (admin) | Stock added or removed by hand, **Damaged**, **Expired**, count found more or less. A reason is required. An admin can **reverse** one usage row, once, with a reason; the stock comes back at the value it left with |
| 5. Return | **Purchase returns** | Goods sent back to the supplier from a received purchase, valued at the current average cost; limited to what was received minus what was already returned and to what is on hand. Cannot be edited or cancelled afterwards. Number such as `PRT-...` |
| 6. Move | **Transfers** | Stock moves between branches of the **same clinic**, at once (it leaves one branch and arrives in the other in a single step). Number such as `TRF-...` |
| 7. Watch | **Stock overview**, **Stock alerts**, **Movements**, **Valuation** | Low-stock list (below the item's minimum), expired and soon-to-expire list (warning window set in **Stock settings**, default 30 days), the full ledger of movements, and stock value |

Stock is valued at a **moving weighted average** per item and branch (quantities to 3 decimals). Every change is a new
ledger row; rows are never edited. Supplier payments are **not** tracked.

**Expenses** (clinic running costs):

```
  Draft --submit--> Submitted --approve--> Approved   (counts in reports and Profit & Loss)
    ^                   |  \--reject--> Rejected --edit--> Draft
    |                   |
    +--- reverse approval (reason) ---- Approved
```

1. **Finance > Expenses** > new: date, category, amount, optional receipt upload (private storage). Save as draft or submit.
2. Only **Draft** and **Rejected** expenses can be edited or deleted. **Submitted** and **Approved** are locked.
3. **Approval rule:** approving needs the approve permission (admin by default), and the person who submitted an expense
   cannot approve it unless they are an admin. Rejecting needs a note. An approved expense can be taken back to draft with a reason, and then stops counting.
4. **Recurring expenses** (**Finance > Recurring expenses**): weekly, monthly, quarterly or yearly schedule with a start date and optional end date. The nightly job at 00:20 creates each due expense as **Submitted** (never
   already approved), so rent still needs an approver. It never creates the same date twice.
5. **Expense categories**: nine defaults per clinic (Rent, Electricity, Internet, Staff-related, Clinical supplies (not
   tracked in stock), Equipment maintenance, Marketing, Office, Other operating) plus your own.
6. **Profit & Loss** (`/expenses/profit-loss`): the headline is **cash basis** (money actually received minus approved
   expenses) with an accrual view beside it, an inventory-cost line on the billed basis, and salary payments as a separate line.

Rules for the owner to decide (the system leaves them open): inventory purchases and expenses are **not linked**; pick one
rule (the purchase is the expense, or stock is expensed when used) so dental materials are never counted twice. Salary
payments are not expenses; do not also enter salary as an expense.

### Stage 10: HR, attendance and payroll

| | |
| --- | --- |
| **Who** | Attendance: receptionist and admin; everything else: admin |
| **Where** | Menu group **Team**: **Attendance**, **Employees**, **Salary**, **Payroll**, **Salary structures**, **My payslips** |

1. **Employees** (`/employees`): the staff list. A login is optional. **Add them to Employees** pulls in every login not listed yet.
   A login and an employee are two records of the same person.
2. **Attendance** (`/attendance`, monthly grid at `/attendance/monthly`): one sheet per day. Statuses **Present**,
   **Absent**, **Half day**, **Leave**, with optional check-in and check-out times and a remark. Staff may mark **today and the
   3 days before**; older dates need the admin; future dates can never be marked.
3. **Salary structures** (`/payroll/structures`): per employee, dated versions: basic salary plus components (earning or
   deduction; fixed amount or percent of basic; an optional "prorate" flag). A version payroll already used is never edited;
   a new start date is needed.
4. **Payroll run** (**Payroll**, `/payroll`), one branch and one month at a time (pick one branch in the top bar first):

```
  Generate -> Draft -> Mark as reviewed -> Reviewed -> Approve -> Approved -> Record payment (each employee) -> Paid
                ^          |                        \--- Reverse (reason) ---> Reversed (kept for history)
                +-reopen---+
```

   - **Generate payroll** (not for a future month): one entry per active employee of the branch who has a salary structure
     and no live payroll for that month. Nobody is generated twice. Nothing is paid by generating.
   - **Draft:** refresh an entry from attendance, add or remove one-off adjustments, then **Mark as reviewed**; a reviewed run can be
     reopened.
   - **Approve** freezes the figures (a negative net pay blocks approval; zero is allowed). Different rights apply to manage,
     approve and pay; the admin has all of them.
   - **Record payment** on an entry is a separate, explicit action (date, mode, reference). It creates the salary payment record and
     marks the entry Paid; the run becomes Paid when every live entry is settled.
   - **Reverse** needs a reason. A whole run can be reversed only while nothing in it is paid; a **paid** entry cannot be
     reversed inside the system.
   - **Payslips**: print or PDF. A person with the "own payslip" right reads only their own approved or paid payslips at **My payslips**.
5. **How pay is worked out** from attendance (the salary month is its calendar days): Present counts as a day; Half day loses
   half a day; Absent is unpaid; Leave is paid and days with no record are paid (both switchable with `PAYROLL_LEAVE_IS_PAID`
   and `PAYROLL_UNMARKED_DAYS_PAID`); days before the joining date are not payable. Basic is prorated; fixed components only
   if the "prorate" flag is set; percentage components are a percentage of the earned basic. The numbers are snapshotted into
   the entry, so later edits never change a payslip. **No PF, ESI, TDS or professional tax is assumed**; only components you
   enter exist. There are no weekly offs, holidays, overtime or loans.
6. **Salary** (`/salary-payments`): the older manual list of salary payments (the same ledger that payroll payments go
   into). **Double-pay warning:** if the employee already has a salary payment recorded for that month (or approved payroll),
   the person must tick a confirmation box before a further payment is saved. Payments created from payroll cannot be edited
   or deleted on this screen.

### Stage 11: reports, dashboards and the audit log

| | |
| --- | --- |
| **Who** | Admin (reports, analytics, GST, audit log); everybody sees their own **Dashboard** |
| **Where** | **Insights**: **Reports** (`/reports`), **Financial analytics** (`/analytics/financial`), **GST reports** (`/gst`), **Audit log** (`/audit-log`); **Finance > Profit & Loss** |

- **Dashboard** (`/dashboard`): today's collection, this month's collection, total outstanding, today's patients, follow-ups
  and appointments, new enquiries, appointments to confirm, overdue EMIs, missed follow-ups, unpaid bills, staff present, a
  30-day collection-by-mode chart, and lists of today's visits, follow-ups and appointments, overdue instalments and recent bills.
- **Reports** (25 of them; each with a date range and a branch picker, each downloadable as **Excel** and **PDF**; the
  screen shows the first 500 rows per table, the exports always contain everything):

| Group | Reports |
| --- | --- |
| Money | Daily Collection, Invoices, Outstanding Dues, EMI Plans, Doctor-wise Revenue, Payments, Branch-wise Revenue, Payment Methods |
| Front desk | Follow-ups, Attendance |
| Salary and payroll | Salary Payments, Payroll: Employee-wise, Payroll: Branch-wise (these need the payroll right too) |
| Expenses | Expenses, Category-wise Expenses, Daily, Monthly and Annual Expenses, Branch-wise Expenses, Expense vs Collection, Profit & Loss Summary |
| Inventory | Stock and Valuation, Low Stock, Expired and Expiring Stock, Stock Movements, Purchases, Reconciliation |

- **Financial analytics:** collection windows (today, yesterday, this week, this month, this year), summary cards (billed,
  collected, outstanding, unpaid and partly paid bills, overdue EMI, discounts), nine charts (daily, monthly and yearly
  revenue, payment methods, outstanding versus collected, branch and doctor performance, new versus returning patients,
  appointment statistics), filters for period (up to 366 days), branch and doctor. It states its accounting basis for every
  figure: cash by payment date for money received, accrual by invoice date for billed. There is no refund figure because
  there are no refunds.
- **GST reports:** an aid for the clinic's accountant, **not a GST return** (no GSTR forms, no e-invoice, no government
  portal link). Filters: financial year (April to March), month or custom range, branch, doctor. Place of supply: the clinic's
  state comes from the first two digits of its GSTIN; if the patient's state is known and different, the sale is inter-state
  (**IGST**), otherwise **CGST plus SGST**. Exports: one Excel workbook, and a CSV per table (monthly, rate-wise, HSN/SAC-wise,
  exempt lines, invoice-wise, tax register). Accrual basis, cancelled invoices excluded.
- **Audit log** (`/audit-log`, admin): every create, change, cancel or delete of invoices, payments, EMI plans, attendance,
  salary payments, appointments, enquiries, patients, visits, users, employees, and of the expense, inventory, payroll, dental,
  records and consultation records. Each row has who, when, the record, and old and new values, written in the **same
  transaction** as the change itself. Filters: type, event, person, dates. Clinical free text is never copied in, only
  that it changed. The log is append-only: there is no edit or delete anywhere in the application. Actions taken in **support
  mode** carry a marker showing the platform owner did them.

### Stage 12: the patient portal

| | |
| --- | --- |
| **Who** | Staff grant access; the patient signs in |
| **Where** | Staff: patient page > **Give portal access** (needs the patient-manage right). Patient: `/patient/login` (under the clinic's address, for example `/harya/patient/login`) |

1. **Staff** press **Give portal access** on the patient page. A password such as `abcd-efgh5` is generated and shown **once**,
   with a WhatsApp and copy message. Nothing is e-mailed.
2. The **patient** opens the login page and signs in with the **UHID** and that password. The UHID is the user name.
3. **Forced password change:** on first sign-in (and after every staff reset) the patient must choose their own password
   (at least 8 characters with letters and numbers, different from the old one).
4. The patient then sees: **My records** (amount due, next appointment, next follow-up, recent visits and bills), **visits**
   (reason, diagnosis and treatment given for each, never staff notes), **bills** and each bill's items and payments. They
   cannot book, pay or edit anything.
5. Staff can **reset** the password (a new one is shown once and must be changed again), **switch access off or on** (a
   switched-off patient is signed out and cannot sign in), and **View as patient** (staff see exactly what the patient
   sees, with an exit button; this is logged).

What is recorded: the portal account, last sign-in time, and an audit-log line for "portal access granted", "reset",
"switched on or off" and "viewed as patient". Sign-in is limited to 5 failed tries per UHID and address, and 20 per address.
A suspended clinic's patients are signed out too.

### Stage 13: the platform side (subscriptions)

| | |
| --- | --- |
| **Who** | Super admin (clinic admin sees their own **Subscription** page) |
| **Where** | **Customers**, **Payments received**, **Activity**, **Demo requests** (`/platform/...`); clinic side **Setup > Subscription** (`/subscription`) |

**Subscription states** (worked out from the organization's dates):

| State | Meaning | What it blocks |
| --- | --- | --- |
| No limit | No trial and no payment on record (an older install) | Nothing |
| **Trial** | Inside the free trial | Nothing |
| **Paid** (active) | Covered by a payment up to the paid-until date | Nothing |
| **Overdue** (grace) | Cover ended, inside the grace days (default 7) | Nothing; staff see a reminder banner |
| **Read-only** | Cover ended and the grace days are over | Staff can still view, search and print everything, but cannot save anything new (a message explains; the API answers 402). The clinic can still open the Subscription page, pay, and switch branch. Recording a payment restores it at once |
| **Suspended** | Switched off by hand | Staff are signed out and cannot sign in; patients are signed out too |

**Recording payments (offline):** on the customer page press **Record a payment**: amount, mode, months covered, date,
reference. The cover moves forward from the day the current cover ends (paying early loses nothing; a lapsed customer restarts
today). Every payment gets a numbered subscription invoice `SUB-2026-00001` (one series for all customers, with the GST split
if `PLATFORM_GST_PERCENT` is set) which the clinic admin can open or download, and which is **e-mailed** to the clinic
admin with a PDF when the payment is recorded. Only the **latest** payment can be undone. Everything appears in **Payments received** and **Activity**.

**Online payment (Razorpay):** the clinic admin opens **Subscription**, picks 1, 3, 6 or 12 months and pays in the Razorpay
window. The amount is the clinic's monthly price times the months (if no price is set, the system says so). The payment
is confirmed twice, by the browser and by the Razorpay **webhook** (`POST /webhooks/razorpay`, signature-checked, only the
events `payment.captured` and `order.paid`), and counted once; an amount or currency mismatch leaves the order unpaid. With the keys blank
the online buttons are hidden.

**Support mode:** on a customer's page press **Sign in as this clinic**. The platform owner is signed in as that clinic's
admin and sees a banner; **Return to the platform** brings them back. A suspended clinic cannot be entered. Starting and
ending are logged in **Activity**, and anything audited meanwhile is marked as done in support mode.

**Demo requests** (`/platform/demo-requests`): people who used **Book a demo** on the marketing site. Each is saved; if
`PRODUCT_DEMO_EMAIL` is set, an e-mail is also sent (failure to send never loses the request).

**Specialty review** (`/platform/specialty-review`, a yellow banner links to it): clinics whose specialty is only a guess from
earlier usage are listed as `pending_review`; the super admin confirms, changes or sets them. Until reviewed nothing an
existing clinic uses is hidden. `php artisan specialty:backfill-report` prints the same list (read-only).

### Stage 14: the public side

| Address | What answers |
| --- | --- |
| `/` on the bare address | The **Coming soon** page (the application name and "Our website is being built") |
| `/<clinic>` | That clinic's **staff sign-in** (`/<clinic>/login`). An address that matches no clinic and no page is a **404** ("unknown clinic = 404") |
| `https://<clinic>.<your domain>` | Same, when `BASE_DOMAIN` is set (wildcard DNS and certificate needed): the clinic's own login page with its name and logo; only its own people can sign in there |
| Marketing host (`HOST_MARKETING`) | The product site: home, features, specialties, pricing, how it works, about, contact, FAQ, privacy policy, terms, **Book a demo** (5 submissions per 10 minutes), `sitemap.xml`, `robots.txt`. `www.` redirects to the bare host |
| App host (`HOST_APP`) | Staff sign-in and staff area, patient portal, REST API, Razorpay webhook. Its bare `/` goes to the dashboard or sign-in |
| Admin host (`HOST_ADMIN`) | Only the platform panel (and sign-in, sign-out, brand pictures). Its bare `/` goes to Customers or sign-in |
| `/up` | Health check |

**Host separation** is controlled by `HOST_SEPARATION` and is **on automatically when `APP_ENV=production`** (off
otherwise). When on, a page requested on the wrong host is a 404, and each host uses its own session cookie, so a login on
one never works on another. When off, a plain `http://127.0.0.1:8002` run serves everything (including the marketing pages
only if you reach it by the marketing host name). The marketing site therefore works only on its own host (section Q).
`PATH_SITES` (default true) keeps the `/<clinic>` path addresses working next to subdomains. Private pages send
`noindex` so search engines skip them.

---

## E. Money rules in one place

| Rule | Detail |
| --- | --- |
| **Integer paise** | All arithmetic is done in whole paise (1 rupee = 100 paise), never floating point. Amounts are stored with 2 decimals |
| **Rounding** | Line GST is rounded to the nearest paisa per line; bill-level GST is scaled in proportion and rounded; EMI instalments absorb the rounding in the last instalment; GST reports split CGST and SGST with an odd paisa going to SGST |
| **GST** | Per line, from the service's GST %. Bill discount reduces the tax proportionally. Reports use HSN/SAC and place of supply (section Stage 11). No e-invoice, no GST return |
| **Numbering** | `PAT-`, `INV-`, `RCP-`, `EMI-`, `APT-` (also `PUR-`, `PRT-`, `TRF-`) then the year then 5 digits, for example `INV-2026-00001`. A locked counter per clinic, type and year makes numbers gap-free in normal use, never reused and safe when two desks work at once. Every clinic starts from 1. Prefixes for patient, invoice and receipt are set in **Settings** (defaults `PAT`, `INV`, `RCP`) and affect only new numbers |
| **Locking** | Every operation that moves money runs in a database transaction that locks the row (`SELECT ... FOR UPDATE`), so two people cannot collect the same balance twice or overpay |
| **Payments are never deleted** | There is no edit or delete route for a payment or an invoice |
| **Cancelling** | A bill is cancelled (admin, with a reason), never deleted. Money already collected stays on record |
| **No refund record** | **There is no refund, credit note or advance/wallet feature.** If a cancelled bill had payments, giving the money back is done outside the system and is not recorded anywhere in it |
| **Back-dating** | Invoice, payment and visit dates may be **any day up to today**, with no earliest limit; only the future is refused. Staff attendance can be corrected 3 days back, the admin any day |
| **Payment modes** | Cash, UPI, Card, Bank transfer, Cheque; a reference number is mandatory for everything except cash |
| **Receipts** | One receipt number per payment row; a payment across several bills prints as one combined receipt |
| **EMI and bills** | A bill on an open EMI plan is paid only through the plan, never twice |
| **Dates and time** | DD-MM-YYYY, `Asia/Kolkata`; appointment times are the clinic's own and are never converted by the browser |

---

## F. How clinics stay separate

```
                         one database
   +---------------------------------------------------------+
   |  organizations (one row per clinic)                      |
   |     |                                                    |
   |     +-- branches (one or more per clinic)                |
   |     |      +-- patients, visits, bills, receipts, EMI,   |
   |     |          follow-ups, appointments, attendance,     |
   |     |          expenses, stock, payroll ...  (branch_id) |
   |     +-- users, doctors, services, departments, settings  |
   |         (shared by the clinic's branches)                |
   +---------------------------------------------------------+
   every clinic-owned row carries organization_id
```

- **`organization_id` on every row.** Each model that belongs to a clinic carries the clinic's id. A **global scope** adds
  `WHERE organization_id = <the signed-in clinic>` to every query automatically, and a second scope does the same for
  `branch_id` on branch records. A new record is stamped with the signed-in clinic and branch. Route binding goes through
  the same scopes, so another clinic's record in a URL is simply "not found". Forms validate ids with clinic-aware rules.
  The tests `TenancyTest` and `ClinicIsolationTest` try to break this.
- **Branches.** A person works in one branch at a time (the top-bar switcher). **Separate per branch:** patients, visits,
  bills, receipts, EMI plans, follow-ups, appointments, attendance, salary entries, stock, expenses and the audit trail.
  A patient is registered in one branch and only that branch sees them (the same person at another branch is registered
  there too). **Shared by all branches of a clinic:** services, doctors, departments, settings and number series.
  A doctor's double booking is checked across branches. Admins can use every branch and **All branches** for a combined view; writes in
  that view go to the person's first branch.
- **What a second clinic can never see:** any patient, visit, bill, payment, stock item, expense, employee, setting, logo
  or audit entry of another clinic; the portal shows a patient only their own rows.
- **The 20 foreign keys, and NOT NULL.** Twenty clinic tables (doctor schedules and time off; inventory batches, categories,
  items, movements, purchase returns, purchases, stocks, suppliers, transfers; patient notes, conditions, documents, medical
  profiles, medications, prescriptions; therapy plans and sessions; visit consultations) were created with an
  `organization_id` column that had no database-level link to `organizations` and could be empty. Two migrations fix that:
  `2027_03_12_100000_add_missing_organization_foreign_keys` adds the foreign key (restrict on delete), so the database
  refuses a row that points at a clinic that does not exist and refuses deleting a clinic that still has records (MySQL
  only; SQLite cannot add a key to an existing table); and `2027_03_13_100000_make_organization_id_not_null_on_tenant_tables`
  makes the column **NOT NULL**, so a row with no clinic at all is refused too. Together they mean a bug in a global scope
  cannot silently save an orphan row in these tables. The NOT NULL migration refuses to run, changing nothing, if a table
  already holds a row with no clinic (it never deletes or invents one). **Other tenant tables still accept an empty
  `organization_id`** (about 21 more, for example `patients`, `invoices`, `payments`, `appointments`, `users`, `settings`):
  some must stay that way (the platform owner's login belongs to no clinic) and the rest have not been reviewed one by
  one (section Q).
- **What a super admin can see.** The platform panel reads across clinics: names, branch counts, usage figures (patients,
  bills this month, logins), last sign-in, subscription and payments, the activity log. The super admin has no clinic and the
  staff area redirects them away; to look inside a clinic they must use **Sign in as this clinic** (support mode, logged and
  bannered).
- **Separate sign-in addresses.** With a clinic subdomain or path, only that clinic's people can sign in there.

---

## G. The Harya website

`harya-website` (`~/Projects/ai/harya-website`) is the public site of **Harya Dental Care**. It is a small, fully
static Laravel 12 app: every page is a Blade view with its text and SEO tags written in the file. **No database, no CMS,
no login, no admin area.** It has its own README.

| | |
| --- | --- |
| Run it | `cd ~/Projects/ai/harya-website && composer install && cp .env.example .env && php artisan key:generate && php artisan serve --port=8003` then open `http://localhost:8003` |
| Pages | Home, About, Treatments (with four treatment pages), Team, Technology, Patient resources, Gallery, Contact, Book, Privacy, Blog, Main-branch page, plus `robots.txt` and `sitemap.xml` |
| Link to the app | The only way out is **Patient Login** (top bar and footer). It points to the address in `PATIENT_PORTAL_URL` (default `http://localhost:8002/harya/patient/login`, which is the patient-portal login of the clinic named `harya` in this app) |
| Phone and WhatsApp | Read from `config/clinic.php` of that project: `CLINIC_NAME`, `CLINIC_PHONE`, `CLINIC_PHONE_TEL`, `CLINIC_WHATSAPP`, `PATIENT_PORTAL_URL` (names only; defaults are in the file, override in its `.env`) |

**What the website forms do:** nothing on a server. The booking and enquiry forms check the fields in the browser and then
open WhatsApp (`https://wa.me/<CLINIC_WHATSAPP>`) with a ready-written message.

**What it does NOT do:** it does **not** send enquiries to the admin panel of `clinic-billing` (so they never appear under
**Enquiries**), has no editor for text or pictures (change the view files), stores nothing, and has no login of its own.
To get a website enquiry into the system, staff log it by hand with **Log an enquiry**.

---

## H. Background jobs and emails

### H1. The three scheduled jobs (`routes/console.php`, times in `Asia/Kolkata`)

| Time | Command | What it does |
| --- | --- | --- |
| 00:10 | `emi:mark-overdue` | Marks unpaid EMI instalments past their due date as **Overdue** |
| 00:15 | `followups:mark-missed` | Marks **Scheduled** follow-ups dated before today as **Missed** |
| 00:20 | `expenses:generate-recurring` | Creates recurring expenses that have fallen due, as **Submitted**, for approval. Safe to run twice |

Each job is set not to overlap with itself. Lists and the dashboard work out Overdue and Missed live, so a missed night is
not a problem; the jobs just keep stored statuses tidy. Two more commands exist for you to run by hand:
`php artisan expenses:seed-categories` (gives every clinic any missing default expense category; never duplicates) and
`php artisan specialty:backfill-report` (read-only list for the specialty review).

**Run the scheduler locally:** in a second terminal, `php artisan schedule:work` (stays in the foreground, checks every
minute). See the schedule with `php artisan schedule:list`. On a server, use one cron line instead:

```cron
* * * * * cd /path/to/clinic-billing && php artisan schedule:run >> /dev/null 2>&1
```

### H2. Mail

- `MAIL_MAILER=log` by default: nothing is sent, mails are written to `storage/logs/laravel.log`. Set a real mailer
  (`smtp`) and `MAIL_FROM_ADDRESS` for production.
- The application sends **two of its own mails**: (1) the **subscription payment receipt** with the PDF invoice, to the
  clinic admin, when a payment is recorded (`SubscriptionPaymentReceived`); (2) the **demo request notification**, to
  `PRODUCT_DEMO_EMAIL`, when someone uses **Book a demo** (`DemoRequestReceived`). Failures are caught and logged; they never lose the data.
- Laravel's standard **e-mail verification** message is also used, but only when `REQUIRE_EMAIL_VERIFICATION=true` (for
  self-signed-up clinics, and when someone changes the e-mail on their profile while that switch is on).
- There is **no password-reset e-mail**: the admin resets staff passwords on **Users**, the super admin resets a clinic admin,
  staff reset a patient's portal password.

### H3. Queue

`QUEUE_CONNECTION=database` is configured, but the application **queues no work today**: no class is queued, mails are sent
immediately, and the appointment event has no listeners. A queue worker has nothing to do; running one is optional and
future-proof (`php artisan queue:work`).

---

## I. The REST API in short

For developers. JSON in, JSON out. The API is a small, mostly read-only window onto the clinic's data for a mobile app or
another system; it cannot create bills or payments.

| | |
| --- | --- |
| **Base URL** | `https://<your app host>/api/v1` (the app host; it is served on the clinic address when `BASE_DOMAIN` is used) |
| **Login** | `POST /api/v1/auth/login` with `email`, `password`, and optionally `device_name` and `abilities`. Answers `201` with a **bearer token** (shown once; only its hash is stored), its expiry, abilities, the user and the branches |
| **Use the token** | `Authorization: Bearer <token>` on every other call |
| **Who may log in** | A clinic login with the `api.access` right (admin, receptionist and doctor have it by default). The super admin and logins of suspended clinics or inactive users are refused |
| **Token life** | 30 days (`API_TOKEN_TTL_DAYS`); at most 10 live tokens per person (`API_MAX_TOKENS_PER_USER`), the oldest are revoked |
| **Branch** | Send `X-Branch: <id>` (or `all`, read-only, for people with 2 or more branches) or `?branch=<id>`; nothing sent means the person's home branch |
| **Format** | Envelope `{"data":..., "meta":..., "links":..., "message":...}`; errors `{"message":..., "errors":{...}}`; paging `?page=` and `?per_page=` (default 25, max 100), `?sort=asc|desc`; money as strings with two decimals (`"1250.00"`); dates `YYYY-MM-DD`, times `HH:MM` |
| **Status codes** | 200, 201, 401 (missing, invalid or expired token), 402 (clinic is read-only: writes refused), 403, 404 (also for other clinics' records), 422, 429 (with `Retry-After`) |
| **Rate limits** | 120 requests a minute per token and 300 per address (`API_RATE_LIMIT`, `API_RATE_LIMIT_IP`); login 5 a minute per e-mail and address and 20 per address (`API_LOGIN_ATTEMPTS`, `API_LOGIN_ATTEMPTS_IP`) |

**Abilities** (a token can be narrowed to some of them at login): `patients:read`, `appointments:read`, `appointments:write`,
`visits:read`, `invoices:read`, `payments:read`, `treatments:read`, `dashboard:read`. A call needs both the person's
permission and the token's ability, then the record's own policy (a doctor reaches only their own patients, so someone else's patient is `403`).

| Group | Endpoints | Needs |
| --- | --- | --- |
| Session | `POST /auth/login`, `POST /auth/logout`, `POST /auth/logout-all`, `GET /auth/me` | token (not for login) |
| Patients | `GET /patients`, `GET /patients/{id}` | patients view, `patients:read` |
| Doctors and appointments | `GET /doctors`, `GET /appointments`, `GET /appointments/{id}`, **`POST /appointments`** (the only write) | appointments view or manage, `appointments:read` or `appointments:write` |
| Visits | `GET /visits`, `GET /visits/{id}` | visits view, `visits:read` |
| Invoices | `GET /invoices`, `GET /invoices/{id}` | invoices view, `invoices:read` |
| Payments | `GET /payments`, `GET /payments/{id}` | collect payments or invoices view, `payments:read` |
| Dental treatment plans | `GET /treatment-plans`, `GET /treatment-plans/{id}` | dental view, `treatments:read`, and the clinic must have Dental enabled |
| Dashboard | `GET /dashboard/summary` | reports view (admin), `dashboard:read` |

Any other path under `/api` answers a JSON 404. Token issue and revoke are audited (never the secret).
There is no OpenAPI file.

---

## J. Data model in plain words

For developers and for the curious owner. Every clinic-owned table carries `organization_id`, and most also `branch_id`.

```
 organizations --< branches >--< users (branch_user)         organizations: one row per clinic
      |               |
      |               +--< patients --< visits --< invoices --< invoice_items
      |               |        |          |           |
      |               |        |          |           +--< payments (receipts)
      |               |        |          +--< visit_consultations
      |               |        +--< appointments, follow_ups, enquiries
      |               |        +--< emi_plans --< emi_installments, emi_payment_allocations, emi_reschedules
      |               |        +--< patient_* (medical records), dental_* (chart, plans)
      |               |        +-- patient_accounts (portal login)
      |               +--< inventory_* , expenses , employees --< attendances, payroll_*, salary_payments
      |
      +--< doctors, departments, services, settings, number_sequences   (shared by the clinic's branches)
      +--< organization_payments, subscription_orders                   (the clinic's subscription)
 activity_logs (audit)  platform_activity (platform audit)  platform_sequences (SUB- numbers)
```

| Area | Main tables |
| --- | --- |
| Organizations, branches, users | `organizations` (state, branch limit, trial, paid-until, grace days, subdomain), `branches`, `branch_user`, `users` (with the super-admin flag), `roles`, `permissions` and their link tables (Spatie), `settings`, `number_sequences`, `organization_specialties`, `sessions`, `cache`, `jobs` |
| Masters | `departments`, `doctors`, `services`, `doctor_schedules`, `doctor_time_offs` |
| Patients and records | `patients`, `patient_accounts`, `patient_medical_profiles`, `patient_conditions`, `patient_medications`, `patient_clinical_notes`, `patient_prescriptions` and `_items`, `patient_documents` |
| Appointments and visits | `appointments`, `visits`, `follow_ups`, `enquiries`, `visit_consultations`, `therapy_plans`, `therapy_sessions`, `dental_findings`, `dental_plans`, `dental_plan_items`, `dental_notes`, `dental_attachments` |
| Billing | `invoices`, `invoice_items`, `payments` |
| EMI | `emi_plans`, `emi_installments`, `emi_payment_allocations`, `emi_reschedules` |
| Inventory | `inventory_categories`, `inventory_items`, `inventory_suppliers`, `inventory_stocks`, `inventory_batches`, `inventory_movements` (the ledger), `inventory_purchases` and `_items`, `inventory_purchase_returns` and `_items`, `inventory_transfers` and `_items` |
| Expenses | `expense_categories`, `expenses`, `expense_recurrings` |
| HR and payroll | `employees`, `attendances`, `salary_payments`, `payroll_structures` and `_lines`, `payroll_runs`, `payroll_entries`, `payroll_entry_lines` |
| Platform and subscription | `organization_payments`, `subscription_orders`, `platform_activity`, `platform_sequences`, `demo_requests`, `api_tokens` |
| Audit | `activity_logs` (append-only: who, when, event, record, old and new values) |

Notes on how it hangs together:

- A **bill** belongs to a patient and optionally to a visit and a doctor; its **payments** hang off the bill (or off an EMI
  plan). A **payment** is also the receipt (receipt number, mode, reference, balance after). `batch_ref` groups the rows of one
  combined receipt.
- An **EMI plan** has instalments; each payment is allocated to instalments (`emi_payment_allocations`); a reschedule keeps the old schedule as a snapshot.
- **Stock** is a ledger: every change is a row in `inventory_movements`; `inventory_stocks` is the cached balance per item and
  branch and `inventory_batches` the lots.
- **Payroll** is separate from the money ledger: paying an entry creates a `salary_payments` row.
- Layers in the code: a thin **controller** validates with a **Form Request**, calls a **service** (the business rules, in a
  database transaction), and returns a view; **policies** decide record-level access; **models** carry the clinic and
  branch scopes. Statuses are PHP **enums**.

**Database facts.**

- **MySQL users model:** one limited **application user** for the app; a separate **test-tool login** (`GATE_DB_*`) for
  throwaway test databases (section C4).
- **Engine and collation:** InnoDB, `utf8mb4` with `utf8mb4_unicode_ci` (the config default). A MySQL server's own default
  is `utf8mb4_0900_ai_ci`, so always create the database with the collation spelled out. The last full MySQL check found one
  collation across all tables.
- **Migrations:** 67 files in `database/migrations` (13 of them dated 2027, from the multi-specialty and website-removal work).
  The last full fresh-install check on MySQL (at 63 migrations) recorded 88 tables, all InnoDB, and 297 foreign keys; the table count was not
  re-counted for this document.
- **Foreign keys:** see section F for the 20 clinic tables that got their `organization_id` key last.

**J4. How a new feature module plugs in (developer rule).** To avoid editing shared files, a module adds its own files:

| Need | Drop a file in |
| --- | --- |
| Routes | `routes/modules/<module>.php`, wrapped in the staff middleware stack (`auth`, `active`, `verified.if.required`, `branch`, `subscription`) |
| Menu items | `config/nav/<module>.php` (label, icon, route, active pattern, permission) |
| Permissions | `database/seeders/permissions/<module>.php` (admin always gets all), then run the roles seeder |
| Audit types | `config/audit_modules/<module>.php` plus `use Auditable;` on the model |
| Styles and scripts | `public/css/modules/<module>.css`, `public/js/modules/<module>.js` (auto-included; prefix selectors) |
| Reports | `config/report_modules/<module>.php` (classes extending `App\Reports\AbstractReport`; the page, Excel and PDF come free) |
| Patient timeline | `config/timeline_modules/<module>.php` |

Everything else (models, services, controllers, requests, views, migrations, tests) goes in new files named for the module.
Add a report, or an audited model, the same way.

---

## K. Security

| Topic | What exists (verified in code) |
| --- | --- |
| **Sign-in rules** | Staff: e-mail and password, "remember me" optional. Wrong-password throttle: 5 per e-mail and address, 20 per address. A login of another clinic is refused at a clinic's own address; inactive people and suspended clinics are signed out. Staff accounts are created by an admin (no staff self-registration); `/start` self-sign-up is off unless `ALLOW_SIGNUP=true` |
| **Password policy** | At least 8 characters with letters and numbers, for staff, clinic admins, platform owner and patients. Passwords are hashed (bcrypt, `BCRYPT_ROUNDS`). A password change signs out the person's other sessions |
| **Throttles** | Patient portal 5 per UHID and address (and 20 per address); API login as in section I; `/start` 6 a minute; Book a demo 5 per 10 minutes; e-mail verification 6 a minute; recurring-expense generate 20 a minute; document upload 30 a minute |
| **Sessions** | Stored in the database, 120 minutes by default, `HttpOnly`, `SameSite=lax`; set `SESSION_SECURE_COOKIE=true` on HTTPS. With host separation each host gets its own session cookie |
| **Permission checks** | Menus hide what a person cannot use, **and** every route checks the permission, then a record policy (for example a doctor's own patients). Super-admin pages need the platform gate |
| **Audit log** | Append-only, written in the same transaction as the change (section Stage 11). Support-mode actions are marked |
| **Security headers** | Every response gets `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (camera, microphone, geolocation off), a **Content-Security-Policy**, and, in production over HTTPS, `Strict-Transport-Security` (180 days, with subdomains). Switches: `SECURITY_HEADERS`, `SECURITY_CSP`, `SECURITY_CSP_REPORT_ONLY`, `SECURITY_HSTS` |
| **CSP and its honest limit** | The policy restricts where scripts, styles, fonts, frames and connections may load from, blocks plugins, `<base>` tricks, framing by other sites and form posts to foreign hosts. But the pages contain about 75 inline script blocks, inline handlers and many inline styles, so `script-src` and `style-src` still allow `'unsafe-inline'`: **it does not stop an injected inline script**. Moving to nonces needs every inline script rewritten first |
| **CSRF** | Every form and AJAX call carries a CSRF token. The only exception is `/webhooks/razorpay`, which is proved by its signature instead |
| **DB privileges** | The app uses a user limited to its own database; the test tool uses a separate login limited to `zz_clinic_gate_*` databases (section C4) |
| **Files** | Clinical, expense and dental files sit on a private disk and are served only through checked routes; types and sizes are limited (10 MB; logo 1 MB; login picture 3 MB) |
| **Other** | No hints on whether a UHID or e-mail exists (equal-cost password checks); API tokens stored as hashes; private pages are marked `noindex`; debug pages must be off in production (`APP_DEBUG=false`) |

**What is NOT protected yet** (see also Q): no two-factor sign-in for anyone, including the platform owner; no password-reset
by e-mail and no alert on repeated lockouts; no automated backups; CSP allows inline scripts; isolation between clinics
depends on global scopes plus tests (any new query that deliberately removes the scopes must be reviewed); rate limits use the
shared cache, so a multi-server deployment needs a shared cache store.

---

## L. Day-to-day cheat sheet

The ten things people do most. Menu names are exactly as they appear.

1. **New patient, bill and payment in one go**
   1. Top bar search, or **Patients**; nothing found, press **Register ... as a new patient**.
   2. Fill name, gender, mobile; press **Register & start bill**.
   3. Choose the doctor and services; type **Paying now** (or **Pay full**) and the mode.
   4. **Save bill**; press **Print bill** or **Print receipt**.
2. **Book an appointment**
   1. **Appointments** > new, or **Calendar** and click an empty time.
   2. Choose patient, doctor, date, time, length; **Save** (it is **Awaiting confirmation**).
   3. Ring or use **WhatsApp**; press **Confirm** and pick how.
3. **Patient arrives**
   1. **Appointments** > **Today**; press **Arrived**.
   2. The visit opens on the patient page; add complaint or notes.
   3. Make the bill (case 1); after treatment press **Completed** on the appointment.
4. **Patient owes from last time**
   1. Search the patient (a red "owes" pill shows).
   2. **Receive payment**; type the amount, mode, reference (not for cash).
   3. Check the split (oldest bill first); confirm; print the combined receipt.
5. **Instalments (EMI)**
   1. Patient page > **More** > **New EMI plan** (or choose an unpaid bill to split).
   2. Enter total, down payment, months or monthly amount, start date, due day; save.
   3. Each month **EMI Dues** > open the plan > **Collect**; print the receipt.
6. **Set a follow-up**
   1. Patient page > **More** > **Set follow-up**; date, reason; save.
   2. **Follow-ups**: **Contact** to log a call; **Complete & record visit** when they come; **Reschedule** if they ask.
7. **Phone or WhatsApp enquiry**
   1. **Enquiries** > **Log an enquiry**; name, mobile, treatment, preferred time.
   2. Call back, mark **Contacted**; press **Book** to turn it into an appointment, or **Close** with a reason.
8. **Mark attendance**
   1. **Attendance** (today's sheet).
   2. Choose Present, Absent, Half day or Leave for each person; save (3 days back at most; admin any day).
9. **Receive stock and record use**
   1. **Inventory > Purchases** > new; add lines; open it and press **Mark received** (enter batch and expiry if tracked).
   2. After a treatment: **Inventory > Record usage**; pick items and quantities.
   3. **Stock alerts** shows what is low or expiring.
10. **Cancel a wrong bill** (admin)
    1. **Bills** > open the bill > **Cancel invoice**; give a reason (5 or more characters).
    2. If it has an EMI plan, cancel the plan first (**EMI Plans** > the plan > cancel).
    3. Make the correct bill again. Remember: money already taken stays on record; there is no refund entry.

Month end for the owner: **Payroll** > **Generate payroll** for the month > **Mark as reviewed** > **Approve** > **Record payment** on each entry; **Reports** for
collections and dues; **GST reports** for the accountant; **Profit & Loss**.

---

## M. Troubleshooting

Real problems seen in this project.

| # | Symptom | Cause | Fix |
| --- | --- | --- | --- |
| M1 | You changed `.env` but nothing changed | `php artisan serve` reads `.env` once at start | Stop the server (Ctrl+C) and start it again. If config was cached (`php artisan config:cache`), run `php artisan config:clear` |
| M2 | `SQLSTATE[HY000] [1045] Access denied for user ...` or "Unknown database" | Wrong `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` or `DB_HOST` in `.env`; the database was never created; or the MySQL user was created for `localhost` while `DB_HOST` is `127.0.0.1` (MySQL treats them as different accounts) | Check the four values (without printing the file in a chat); create the database; create the user for the same host as `DB_HOST` and grant it on `clinic_billing.*` (section C4); restart the server |
| M3 | An appointment cannot be seen on the **Calendar** | The calendar grid shows **07:00 to 22:00** only. An appointment at **12:00 AM** is **midnight** (00:00), which is outside the grid. **12:00 PM** is noon | Find it in the **Appointments** list (it is there), open it and change the time to the right one (for noon choose 12:00 PM). The system refuses an appointment that would run past midnight |
| M4 | `Could not open input file: artisan`, or a command seems to do nothing | You are in the wrong folder (the home folder, or the other project) | `cd ~/Projects/ai/clinic-billing` first and check with `pwd`. `harya-website` has its own `artisan` and no database |
| M5 | `Failed to listen on 127.0.0.1:8002 ... Address already in use` | An earlier server is still running | Stop the old one, or pick another port (`--port=8012`). The usual ports are 8002 (this app) and 8003 (`harya-website`); `PATIENT_PORTAL_URL` of the website must match the app's port |
| M6 | `migrate` or `db:seed` asks "Application In Production?" | `APP_ENV` is `production` | Only add `--force` when you are sure you are on the right database. Never run `migrate:fresh`, `composer demo` or `db:wipe` on a database that holds data |
| M7 | Test results are wrong or strange when two test runs overlap | Two suites started at the same time in one folder (and the MySQL gate uses one throwaway database per run) | Run **one suite at a time** and wait for the final `Tests:` line. (The exact mechanism was not re-diagnosed for this document; the rule comes from experience in this project) |
| M8 | Pages unstyled, dropdowns dead | The server cannot reach the CDNs | Allow outbound HTTPS, or vendor the libraries into `public/vendor/` and edit `resources/views/partials/assets-head.blade.php` and `assets-scripts.blade.php` |
| M9 | "Overdue" or "Missed" look stale | The scheduler is not running | `php artisan schedule:work` (local) or the cron line (server); or run the command by hand |
| M10 | Role or permission changed, no effect | Cached permissions | `php artisan permission:cache-reset` |
| M11 | PDF shows boxes instead of the rupee sign | The bundled DejaVu font was changed | Keep the DejaVu `font-family` in `resources/views/partials/doc-style.blade.php` |
| M12 | "This address belongs to another clinic" (403) | Signed in as clinic A on clinic B's address | Use your own clinic's `/<clinic>/login` |
| M13 | `/<clinic>` shows 404 | No clinic has that address name (or it is a reserved word) | Check the clinic's web address on **Customers** > the customer |

---

## N. Testing

| | |
| --- | --- |
| **SQLite suite (default)** | `php artisan test` runs the whole suite in memory (SQLite; cache, session and mail are in-memory too). It never touches a real database. `./vendor/bin/pint` checks code style |
| **Last verified numbers** | SQLite: **1340 passed, 4 skipped** (the 4 are MySQL-only tests that skip there with a message). MySQL: **1344 tests** passed |
| **Why also MySQL** | SQLite ignores row locks (`SELECT ... FOR UPDATE`), cannot add foreign keys to existing tables, and has no MySQL collation. So MySQL has its own run |
| **One suite at a time** | Never run two suites at the same time (section M7). Wait for the final line |

**MySQL runs go only through the gate** (`scripts/mysql-gate/gate.sh`). It uses the limited `GATE_DB_*` login, creates a
throwaway database named `zz_clinic_gate_<14-digit timestamp>[_tag]`, refuses any other name (the PHPUnit bootstrap aborts
unless the name matches), reads the password from `.env` into the child process only and never prints it, and drops only
databases it created.

```bash
cd ~/Projects/ai/clinic-billing
DB=$(bash scripts/mysql-gate/gate.sh create mytry | tail -1)   # prints the new database name
bash scripts/mysql-gate/gate.sh migrate $DB                    # optional: migrate (add --seed for roles)
bash scripts/mysql-gate/gate.sh phpunit $DB                    # the whole suite on MySQL (slow)
bash scripts/mysql-gate/gate.sh drop $DB                       # always drop it afterwards
```

Other gate commands: `list` (leftover gate databases), `artisan <db> ...`, `fresh-run <command>` (create, migrate, seed, run,
always drop). The MySQL config is `phpunit-mysql-gate.xml`. **Never point tests at `clinic_billing`.**

**What the MySQL validation found** (all invisible on SQLite, all fixed): (1) deadlocks when creating number counters and
stock rows (two desks at the same instant could get an error): fixed by locking first and creating only when missing;
(2) payroll generated twice at once crashed on a unique-key race: now serialised per branch with a friendly message;
(3) editing an appointment un-confirmed it because MySQL returns times as `10:30:00` and the form sends `10:30`: times are
now compared as `HH:MM:SS`; (4) report rows with equal totals came back in random order: a second sort key was added. Parallel-process
checks confirmed one winner for simultaneous bookings, stock use, payments, payroll runs, recurring expenses and patient registrations,
with no duplicate numbers, no negative stock and no overpaid bill.
**Not verified:** the exact production MySQL 8 version; multi-server setups; very large data; heavy sustained load. The
local server used for the validation was a Homebrew MySQL; repeat the run on the production version (section O).

---

## O. Deployment notes

**This is a checklist, not a record of anything done.** Nothing here has been run for a production server.

- [ ] Linux server, Nginx or Apache, document root = the `public/` folder only; HTTPS certificate (wildcard if clinics use subdomains)
- [ ] PHP 8.2+ with the extensions in section C1, Composer 2, MySQL 8; `storage/` and `bootstrap/cache/` writable by the app user
- [ ] `.env`: `APP_ENV=production`, `APP_DEBUG=false`, real `APP_URL` (https), `LOG_LEVEL=warning` or `error`, a dedicated database user, `chmod 600 .env`. Never commit `.env` or dumps; never change `APP_KEY` on a system with data
- [ ] `composer install --no-dev --optimize-autoloader`, `php artisan key:generate --force` (first install only), `php artisan migrate --force`, roles seeder with `--force`, `php artisan clinic:make-owner <email>`
- [ ] Do not run `DemoDataSeeder` (it has no production guard and uses a published demo password); never run `migrate:fresh` or `db:wipe`
- [ ] **HTTPS and HSTS:** redirect HTTP to HTTPS; `SESSION_SECURE_COOKIE=true`. The application sends `Strict-Transport-Security` itself in production over HTTPS (180 days, with subdomains); check with `curl -I`. Do not lengthen it until certificate renewal is automated
- [ ] **Scheduler:** the cron line in section H1. **Queue:** nothing is queued today; a worker is optional
- [ ] **Mail:** `MAIL_MAILER=smtp` with host, port, username, password and a real `MAIL_FROM_ADDRESS`; test by recording a payment for a test clinic or signing up at `/start`
- [ ] **Razorpay (only if you take online payments):** set `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`; in the Razorpay dashboard add the webhook `https://<app host>/webhooks/razorpay` for events `payment.captured` and `order.paid`; copy its secret into `RAZORPAY_WEBHOOK_SECRET`. Test with Razorpay test keys first. A call with no signature should answer `400 Invalid signature`
- [ ] **Host separation and DNS:** `HOST_SEPARATION=true`; point `HOST_MARKETING`, `HOST_APP` and `HOST_ADMIN` (and `www.` of the marketing host) at the server; for per-clinic subdomains set `BASE_DOMAIN` and add wildcard DNS and a wildcard certificate. The shipped host values are placeholders (`yourproduct.localhost` and friends)
- [ ] Your details: `PRODUCT_*` (marketing site), `PLATFORM_*` and `PRICE_PER_BRANCH` (subscription invoices), `SUPPORT_CONTACT`, `TRIAL_DAYS`, `DEFAULT_BRANCH_LIMIT`, `ALLOW_SIGNUP` decision
- [ ] **Backups (none are automated):** a daily database dump (`mysqldump --single-transaction`, utf8mb4) **and** an archive of `storage/app/private` and `storage/app/public` (clinical files are not in the dump), stored off the server, encrypted, outside the project folder, and a **restore actually tested** into a throwaway database
- [ ] `php artisan optimize` after every deploy and after every `.env` change
- [ ] Specialty review: `php artisan specialty:backfill-report`, then review every `pending_review` clinic at `/platform/specialty-review` before go-live
- [ ] Smoke test: site loads on HTTPS; `.env` and `storage/` return 404; an error page shows no stack trace; platform owner lands on **Customers**; a test clinic can bill, pay and print; Excel and PDF exports work; `/` shows Coming soon; `schedule:list` shows three jobs
- [ ] Repeat the MySQL validation (section N) on the exact production MySQL version

**Each later deploy:** back up the database and files; `php artisan down`; deploy code; `composer install --no-dev --optimize-autoloader`;
`php artisan migrate --force`; if the release adds permissions, run the roles seeder with `--force` (it **resets the three
built-in roles** to their defaults, so custom changes to them are lost); `php artisan cache:clear` then `optimize`;
`php artisan up`; smoke test.

**Rollback:** the only real rollback is restoring the backup taken before the deploy. After real use, `migrate:rollback` can
lose data (for example earlier language columns cannot be recovered, and tables added by later modules are dropped with
whatever they hold). Test any rollback on a restored copy, never on production.

---

## P. Glossary

| Term | Meaning |
| --- | --- |
| **Organization** | A customer clinic (the "tenant"). All its data carries its `organization_id` |
| **Branch** | One location of a clinic. Most records belong to one branch |
| **Super admin / platform owner** | The software owner's login: no clinic, manages all customers at `/platform` |
| **Clinic admin** | The role that manages one clinic (all clinic permissions) |
| **UHID** | Unique patient ID, for example `PAT-2026-00001`; also the patient's portal user name |
| **Visit** | One attendance of a patient on a day: complaint, diagnosis, treatment |
| **Bill / Invoice** | What was done and what it costs (`INV-...`). Never edited or deleted, only cancelled |
| **Receipt** | Proof of one payment (`RCP-...`) |
| **EMI / instalment plan** | A payment schedule for a large treatment (`EMI-...`) with monthly instalments |
| **Down payment** | Money taken at the start of an EMI plan; the rest is financed |
| **Paise** | One hundredth of a rupee; all money maths is done in whole paise |
| **GST, CGST, SGST, IGST** | Indian goods and services tax; CGST plus SGST inside a state, IGST between states |
| **GSTIN** | The clinic's 15-character GST number |
| **HSN / SAC** | Government code for the type of goods or service, printed on GST invoices |
| **Audit log** | The append-only record of who changed what and when |
| **Support mode / impersonation** | The platform owner signs in as a clinic's admin to help, with a banner and a log entry |
| **Host separation** | Each part of the product (marketing, app, admin) answers only on its own web address |
| **Placeholder clinic** | The unconfigured "My Clinic" of a fresh install, marked **Setup pending** |
| **Specialty** | A medical field enabled for a clinic (Dental, General Medicine, ...); decides which modules show |
| **Grace days** | Days after a subscription ends during which the clinic still works, with a reminder |
| **Read-only mode** | A lapsed clinic can view and print but cannot save |
| **Moving weighted average** | The stock valuation method: each purchase re-averages the unit cost |
| **Scheduler** | The part that runs the three nightly jobs (`schedule:work` or a cron line) |
| **Throwaway database** | A temporary MySQL database (`zz_clinic_gate_*`) used only for tests, then dropped |

---

## Q. Known limits and not-yet-done items

Stated plainly, so nobody is surprised.

**Security and access**

- The platform owner (super admin) signs in with **a password only**: no two-factor sign-in, for anyone.
- There is no self-service password reset by e-mail; resets are done by an admin.
- The Content-Security-Policy allows inline scripts, so it does not stop an injected inline script (section K).
- A **receptionist can read diagnoses**: they may open visits (visit view and edit rights), and a visit holds the
  complaint, diagnosis, treatment and notes. They cannot open the medical record, prescriptions or documents.
- About 21 other tenant tables (for example `patients`, `invoices`, `payments`, `appointments`, `visits`, `employees`, `users`, `settings`) still accept an empty `organization_id`. The 20 tables listed in section F are now NOT NULL with a foreign key. Making the rest NOT NULL needs a table-by-table review (some, such as the platform owner's row in `users`, are empty on purpose).
- `DemoDataSeeder` has no production guard and uses a published demo password; do not run it on a real database.

**Money and accounting**

- **No refund, credit-note or advance/wallet record exists.** Cancelling a bill keeps the money already taken on record; giving it back is outside the system.
- **Back-dating is allowed:** bills, payments and visits can be dated any day up to today.
- No GST return, e-invoice or portal connection; GST reports are an accountant's aid. No B2B/B2C split, reverse charge or cess.
- Inventory purchases and expenses are not linked, supplier payments are not tracked, and a purchase return cannot be edited or cancelled.
- Payroll assumes no PF, ESI, TDS or professional tax, and has no weekly offs, holidays, overtime or loans.
- Reports are admin-only because they include salary and revenue figures.

**Website and public side**

- **Harya website enquiries do not reach the admin panel.** Its forms only open WhatsApp.
- The **marketing site works only on its own host** (`HOST_MARKETING`); on a plain `http://127.0.0.1:<port>` run it is not served.
- Marketing text such as privacy policy and terms must be reviewed by you (`PRODUCT_LEGAL_REVIEWED`); nothing is invented, blank settings show nothing.

**Operations**

- **No automated backups.** Nothing dumps the database or the private files for you.
- **Optional keys are not configured by default:** Razorpay (online payment buttons hidden), mail (`log`, so nothing is sent), `PRODUCT_*`, `PLATFORM_*`, `PRICE_PER_BRANCH`.
- No automatic reminders (appointments, follow-ups, EMI dues, subscription ends): WhatsApp is a click-to-chat link and nothing is sent automatically. The hook for it exists but nothing listens.
- Nothing is queued; exports and mail run immediately.
- The front-end libraries load from public CDNs; a server with no internet needs them vendored.
- The MySQL validation was run on a local server, **not on the production MySQL 8 version**.
- The invoice screen's JavaScript repeats the PHP calculator and must be kept in step with it (a developer note).

**Product scope**

- Not a hospital management system: no pharmacy, lab orders or ward management.
- English only (screens and PDFs). The specialties Dental, General Medicine, Physiotherapy, Eye care and Dermatology have real
  forms; ENT, Orthopaedics, Paediatrics, Gynaecology and Custom have a basic form only.
- The clinic admin cannot change the clinic's specialties; the platform owner does.
- The REST API is mostly read-only (one write: book an appointment) and has no OpenAPI file.
- A paid payroll entry cannot be reversed inside the system.

Not verified in this review: the numbers of rows or tables on a live database (no database was touched), the speed of the
MySQL suite, and anything that needs a browser (the screens were read from code and tests, not driven by hand).
