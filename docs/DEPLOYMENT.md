# Production deployment checklist

For a Laravel 12, PHP 8.2+, MySQL 8 installation of Clinic Billing.

**This document describes steps only. Nothing in it has been run, and no deployment is performed by writing or reading it.**
Items marked **verify** are not confirmed by the files this checklist was written from. Check them on the real server before go-live.

Related documents:
- `docs/transformation/PLAN.md` (sections 4, 9, 9b, 11, 14, 16): placeholder clinic, migrations, destructive changes, rollback limits.
- `docs/phase-a3-inventory-accounting.md`, `docs/phase-b1-consultations.md`, `docs/phase-b2-website-onboarding.md`.
- `docs/mysql-validation.md` (MySQL validation notes; not reviewed for this checklist, **verify**).

## 0. Ground rules

- Never run a migration, seeder or reset against a database you have not identified by name and host.
- Never regenerate `APP_KEY` on an installation that has data.
- Never commit `.env`, database dumps, or `storage/app/private` to git. Check that `.gitignore` covers `.env`, `storage/*.key`, `storage/app/backups/` and any dump files (**verify**).
- Do not run `DemoDataSeeder` or `HaryaTeamSeeder` on a production database.

## 1. Server requirements

- Linux server with Nginx or Apache. The web root must be the `public/` directory only. The application folder must not be web-accessible.
- HTTPS certificate. For per-clinic subdomains, a wildcard certificate.
- PHP 8.2 or newer with the extensions `pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`, `xml`.
- Composer 2.
- MySQL 8 with the `utf8mb4` character set. Use the exact production MySQL 8 minor version for the final validation (section 16).
- Writable directories for the application user: `storage/` and `bootstrap/cache/`.
- A cron entry for the Laravel scheduler, and a process manager (for example Supervisor) for the queue worker.
- Outbound HTTPS to the front-end CDNs used by the pages (Bootstrap, jQuery, DataTables, Select2, SweetAlert2, Toastr, Chart.js, FullCalendar, fonts), unless they are vendored locally (README, "Offline use"). Outbound HTTPS to Razorpay if online payments are used, and to Google Places if the Google rating is used.
- An SMTP server if e-mail is used (`MAIL_MAILER=smtp`).
- Server timezone is not critical because the application sets `APP_TIMEZONE`, but cron times are server-local (**verify**).

## 2. Environment variables

Copy `.env.example` to `.env` and set every value below. Keep `.env` readable only by the deployment user (`chmod 600 .env`).

**Secret** means the value must never be shared, committed or put in a ticket. Store it in a password manager or your secret store.

| Variable | `.env.example` value | Production value and notes | Secret |
| --- | --- | --- | --- |
| `APP_NAME` | `"Clinic Billing"` | Name shown in the app and in e-mail | no |
| `APP_ENV` | `local` | **`production`** | no |
| `APP_KEY` | blank | Generated once with `key:generate` (section 3). Never change it on an installation with data | **yes** |
| `APP_DEBUG` | `true` | **`false`**. Debug mode shows stack traces | no |
| `APP_URL` | `http://localhost` | Your real `https://` address | no |
| `APP_TIMEZONE` | `Asia/Kolkata` | Keep. All "today" and date logic uses this | no |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE` | `en` | Keep `en` (the app is English only) | no |
| `APP_FAKER_LOCALE` | `en_US` | Only used by fake data in tests. No production effect | no |
| `APP_MAINTENANCE_DRIVER` | `file` | Keep `file` unless you use a shared store | no |
| `APP_MAINTENANCE_STORE` | commented | Only if `APP_MAINTENANCE_DRIVER=cache` | no |
| `PHP_CLI_SERVER_WORKERS` | commented | Development only (`php artisan serve`). Ignore in production | no |
| `BCRYPT_ROUNDS` | `12` | Keep, or raise. Affects login time | no |
| `LOG_CHANNEL`, `LOG_STACK`, `LOG_DEPRECATIONS_CHANNEL` | `stack`, `single`, `null` | Keep. Logs go to `storage/logs` (**verify** rotation) | no |
| `LOG_LEVEL` | `debug` | **Change to `warning` or `error`** to keep logs quiet and avoid recording personal data | no |
| `DB_CONNECTION` | `mysql` | `mysql` | no |
| `DB_HOST`, `DB_PORT` | `127.0.0.1`, `3306` | Your MySQL host and port | no |
| `DB_DATABASE` | `clinic_billing` | Production database name. Confirm it before any command | no |
| `DB_USERNAME` | `root` | **Create a dedicated user** with privileges on this database only. Do not use root | no |
| `DB_PASSWORD` | blank | Password of that user | **yes** |
| `SESSION_DRIVER` | `database` | Keep | no |
| `SESSION_LIFETIME` | `120` | Minutes. Adjust to your clinic's policy | no |
| `SESSION_ENCRYPT` | `false` | Consider `true` (**verify** the effect on existing sessions) | no |
| `SESSION_PATH`, `SESSION_DOMAIN` | `/`, `null` | Keep unless you have a specific reason | no |
| `SESSION_SECURE_COOKIE` | not in `.env.example` | Set **`true`** under HTTPS (README, section 8). **verify** the key name in `config/session.php` | no |
| `BROADCAST_CONNECTION` | `log` | Keep (no broadcasting is configured) | no |
| `FILESYSTEM_DISK` | `local` | Keep | no |
| `QUEUE_CONNECTION` | `database` | Keep. Run a queue worker (section 7) | no |
| `CACHE_STORE` | `database` | Keep. Requires the cache table (**verify**) | no |
| `CACHE_PREFIX` | commented | Only if several apps share one cache store | no |
| `MEMCACHED_HOST` | `127.0.0.1` | Only if the memcached store is used | no |
| `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PORT` | `phpredis`, `127.0.0.1`, `6379` | Only if Redis is used. Otherwise ignored | no |
| `REDIS_PASSWORD` | `null` | Only if Redis is used, with a real password | **yes** (if Redis) |
| `MAIL_MAILER` | `log` | **`smtp`** (or another real transport). `log` means no e-mail is sent | no |
| `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT` | `null`, `127.0.0.1`, `2525` | Your SMTP server, port and scheme (`tls` or `null`) | no |
| `MAIL_USERNAME` | `null` | SMTP user | yes (account name) |
| `MAIL_PASSWORD` | `null` | SMTP password | **yes** |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | `hello@example.com`, `"${APP_NAME}"` | **Change the address** to a sender you control. Subscription invoices are e-mailed from here | no |
| `ADMIN_NAME` | `"Administrator"` | Name of the optional clinic admin created by the seeder | no |
| `ADMIN_EMAIL` | **blank** | Leave blank unless you want the seeder to create a clinic admin (section 6) | no |
| `ADMIN_PASSWORD` | blank | Only used when `ADMIN_EMAIL` is set. Blank means a random password is generated and printed once | **yes** (if set) |
| `SUPER_ADMIN_EMAIL` | blank | Your platform owner e-mail. Optional: `clinic:make-owner` is the normal route (section 4). **verify** what the seeder does with it | no |
| `SUPER_ADMIN_PASSWORD` | blank | Platform owner password, if the seeder path is used. **verify** its behaviour when blank | **yes** (if set) |
| `ALLOW_SIGNUP` | `false` | `false` unless clinics may register themselves at `/start` | no |
| `DEFAULT_BRANCH_LIMIT` | `1` | Branches a new clinic starts with | no |
| `TRIAL_DAYS` | `14` | Trial length for new clinics | no |
| `PRICE_PER_BRANCH` | `0` | Your price per branch per month, in rupees | no |
| `SUPPORT_CONTACT` | blank | Shown to lapsed clinics | no |
| `PLATFORM_NAME` | `"Your Company Name"` | Your company name, printed on subscription invoices | no |
| `PLATFORM_ADDRESS`, `PLATFORM_GSTIN` | blank | Your details for invoices | no |
| `PLATFORM_GST_PERCENT` | `0` | GST rate if your price includes GST | no |
| `PAYMENT_INSTRUCTIONS` | blank | Shown to customers who pay you directly | no |
| `RAZORPAY_KEY_ID` | blank | Razorpay key id. Blank hides the "Pay online" buttons (section 10) | no (identifier) |
| `RAZORPAY_KEY_SECRET` | blank | Razorpay key secret | **yes** |
| `RAZORPAY_WEBHOOK_SECRET` | blank | Secret set on the Razorpay webhook | **yes** |
| `BASE_DOMAIN` | blank | Per-clinic subdomains, for example `yourapp.com` (section 11). Blank disables them | no |
| `REQUIRE_EMAIL_VERIFICATION` | `false` | `true` if self-signed-up clinics must confirm their e-mail. Needs working `MAIL_*` | no |

Keys mentioned in the README and other docs but **not** in `.env.example` (**verify** names and defaults in `config/`):
- `GOOGLE_PLACES_API_KEY` (**secret**): Google rating and reviews on the website. Optional.
- `RECORDS_DISK`, `RECORDS_MAX_UPLOAD_KB`: clinical file storage (section 9).
- `API_TOKEN_TTL_DAYS`, `API_MAX_TOKENS_PER_USER`, `API_RATE_LIMIT`, `API_RATE_LIMIT_IP`, `API_LOGIN_ATTEMPTS`, `API_LOGIN_ATTEMPTS_IP`: REST API limits. Optional.
- `PAYROLL_LEAVE_IS_PAID`, `PAYROLL_UNMARKED_DAYS_PAID`: payroll behaviour. Optional.

Secrets in this list: `APP_KEY`, `DB_PASSWORD`, `REDIS_PASSWORD` (if used), `MAIL_USERNAME`, `MAIL_PASSWORD`, `ADMIN_PASSWORD` (if set), `SUPER_ADMIN_PASSWORD` (if set), `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET`, `GOOGLE_PLACES_API_KEY`.

The `.env.example` values that must not reach production unchanged: `APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://localhost`, `DB_USERNAME=root`, `LOG_LEVEL=debug`, `MAIL_MAILER=log`, `MAIL_FROM_ADDRESS=hello@example.com`.

After editing `.env`, run `php artisan config:clear` and then `php artisan config:cache`. The application reads configuration through `config()`, so cached config must be rebuilt after any change.

## 3. First install (empty database)

Each step is one command. Run them from the application folder as the application user.

1. **Create the database and a dedicated user.** Use a long random password kept in your password manager. Do not put it in shell history.
   ```bash
   mysql -u root -p -e "CREATE DATABASE clinic_billing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   mysql -u root -p -e "CREATE USER 'clinic_app'@'localhost' IDENTIFIED BY 'REPLACE_WITH_STRONG_PASSWORD'; GRANT ALL PRIVILEGES ON clinic_billing.* TO 'clinic_app'@'localhost';"
   ```
   Use the same host name as `DB_HOST` in `.env` (**verify**: `localhost` and `127.0.0.1` are different MySQL accounts).

2. **Install dependencies without development packages.**
   ```bash
   composer install --no-dev --optimize-autoloader
   ```

3. **Create `.env`** from `.env.example` and set every value in section 2.
   ```bash
   cp .env.example .env
   chmod 600 .env
   ```

4. **Generate the application key** (first install only).
   ```bash
   php artisan key:generate --force
   ```

5. **Create the tables.**
   ```bash
   php artisan migrate --force
   ```

6. **Create roles and permissions** (no demo data, no admin).
   ```bash
   php artisan db:seed --class=RolesAndPermissionsSeeder --force
   ```
   Running `php artisan db:seed --force` without a class also runs `AdminUserSeeder`, which creates a clinic admin only when `ADMIN_EMAIL` is set (section 6). **verify** whether `DatabaseSeeder` also handles `SUPER_ADMIN_EMAIL`.

7. **Create the platform owner login** (section 4).
   ```bash
   php artisan clinic:make-owner you@yourcompany.com
   ```

8. **Create the storage link** so the clinic logo shows.
   ```bash
   php artisan storage:link
   ```
   The README also says the logo is served by the application itself, so this link may not be needed. **verify**, because the troubleshooting section says the logo does not show without it.

9. **Build the caches.**
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
   `php artisan optimize` does the same three steps. Run it again after every deploy and after every `.env` change.

10. **Set up the scheduler and the queue worker** (section 7), **HTTPS and HSTS** (section 8), and the **storage layout** (section 9).

11. **Set up the first clinic** (section 4).

12. **Complete the specialty review** before go-live (section 12).

Do not run `php artisan migrate:fresh` or `db:wipe` on a production database. Those commands delete data.

## 4. Platform owner and the first clinic

**Platform owner.** `php artisan clinic:make-owner you@yourcompany.com` asks for a password, or generates one if you press enter (**verify** the prompt). The platform owner belongs to no clinic and cannot open any clinic's data directly. Sign in and you are sent to **Customers** (`/platform/organizations`).

**The placeholder clinic.** A fresh install has one organization named "My Clinic" with one branch, "Main Branch". The application marks it as a **placeholder** (`setup_state = placeholder`), shows a **"Setup pending"** badge, and excludes it from customer counts, revenue, subscription reminders and overdue handling (PLAN section 4).

**Set up the first clinic.** On Customers, open the placeholder and press **"Set up this clinic"**. The form asks for:
- the clinic name,
- the primary specialty (the form options and the specialty presets are described in `docs/phase-b2-website-onboarding.md`),
- the branch details,
- the first clinic admin (name, e-mail, password).

This renames the organization, sets the specialty, applies the specialty presets (departments, services with starting fees, inventory categories, website wording), creates the clinic admin, and marks the clinic `configured`.

**Warnings:**
- The placeholder becomes `configured` **permanently** as soon as it holds any evidence: one patient, visit, invoice, a changed setting, a second branch, an API token, a paid subscription, and so on (PLAN section 4). **Do not use the placeholder to test the system.** Use a real clinic, or create a second organization for tests.
- Creating a second organization is also possible. It becomes `configured` automatically if it has evidence, and otherwise stays a placeholder until set up.
- The clinic admin should then fill in *Settings* (name, address, GSTIN, prefixes) **before the first invoice**, add the real staff under *Users*, and sign in with their own password.

## 5. Platform owner login and support mode

- Use the platform owner login only to manage customers. To help a clinic, use **"Sign in as this clinic"** (support mode). It is logged and shows a banner.
- Keep the platform owner e-mail and password separate from any clinic login.

## 6. Admin account behaviour (`ADMIN_EMAIL`, `ADMIN_PASSWORD`)

- **No clinic admin is created unless `ADMIN_EMAIL` is set.** A blank `ADMIN_EMAIL` (the `.env.example` default) creates none.
- **With `ADMIN_EMAIL` set**, `AdminUserSeeder` creates that clinic admin. Run `php artisan db:seed --class=AdminUserSeeder --force` after the roles seeder (**verify** that it can run on its own and which organization it attaches to on a fresh install).
- **With `ADMIN_PASSWORD` blank**, a random password is generated and **printed once in the seeder output**. Copy it into your password manager at once. It is not stored anywhere readable.
- **With `ADMIN_PASSWORD` set**, that password is used. Use a strong password.
- Re-running the seeder never overwrites an existing password (README).
- The demo admin `admin@clinic.test` with the demo password (`Admin@12345`, see the README) exists **only** after `DemoDataSeeder` runs with `ADMIN_EMAIL` unset (B-2 notes). Never run `DemoDataSeeder` in production, and never use the demo password.
- The first clinic can also get its admin from **Set up this clinic** (section 4). You do not need `ADMIN_EMAIL` for that.

## 7. Scheduler and queue worker

**Scheduler.** Add one cron line for the application user:
```cron
* * * * * cd /path/to/clinic-billing && php artisan schedule:run >> /dev/null 2>&1
```

Scheduled jobs known from the documentation:

| Time | Command | What it does |
| --- | --- | --- |
| 00:10 | `emi:mark-overdue` | Flags unpaid EMI instalments past due as Overdue |
| 00:15 | `followups:mark-missed` | Marks scheduled follow-ups from before today as Missed |
| 00:20 | `expenses:generate-recurring` | Creates due recurring expenses |
| nightly | Google Places read | Refreshes Google rating and reviews, if configured (README) |

Run `php artisan schedule:list` to confirm the real schedule on the server (**verify** the times and the visitor-log pruning job `website:prune-visits`). Missed nights are not critical: lists and the dashboard calculate overdue status live.

**Queue worker.** `QUEUE_CONNECTION=database`. The README says most work runs synchronously, but a worker is still needed for any queued jobs (**verify** which jobs are dispatched). Run it under Supervisor:
```ini
[program:clinic-billing-queue]
command=php /path/to/clinic-billing/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=deploy
autostart=true
autorestart=true
stopwaitsecs=3600
```
After every deploy, run `php artisan queue:restart`. Check that the `jobs` table exists (`php artisan queue:table` only if it is missing; **verify**).

## 8. HTTPS, HSTS and cookies

- Serve the site only over HTTPS. Redirect HTTP to HTTPS at the web server.
- Set `APP_URL` to the `https://` address.
- Set `SESSION_SECURE_COOKIE=true` (README, section 8).
- Send the HSTS header from the web server (the application may not set it; **verify** with `curl -I https://yourdomain`). For example, in Nginx:
  ```nginx
  add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
  ```
  `includeSubDomains` applies to every subdomain, including clinic subdomains (section 11). They must all be on HTTPS (the wildcard certificate covers this). Add `preload` only after you have confirmed that every subdomain is on HTTPS.
- Do not enable HSTS with a long `max-age` until the certificate renewal is automated and tested.

## 9. Storage and clinical files

- **Document root is `public/`.** Nothing else in the application folder may be web-accessible. Verify with `curl -I https://yourdomain/.env` and `curl -I https://yourdomain/storage/app/private/` (both should return 404).
- **Private disk.** Clinical, expense and dental files live on the private disk under `storage/app/private` (README, upgrade step 5). The web server must not serve it. Its location can be changed with `RECORDS_DISK` (**verify** the allowed values in `config/`).
- **Public files.** The website images and other public uploads are under `storage/app/public` (**verify**).
- **Permissions.** The application user owns `storage/` and `bootstrap/cache/`, and no other user can read `.env` or the storage folders.
- **Backups must include `storage/app/private` and `storage/app/public`** (section 10). Clinical files are not in the database dump.

## 10. Backups and restore

**Backups are the only real rollback.** Take one before every deployment and once a day in production.

1. **Dump the database** (only `clinic_billing`):
   ```bash
   mysqldump --single-transaction --routines --triggers --default-character-set=utf8mb4 \
     -u BACKUP_USER -p clinic_billing | gzip > /secure/backups/clinic_billing_$(date +%Y%m%d_%H%M).sql.gz
   ```
   `--single-transaction` gives a consistent copy of InnoDB tables without locking the application.
2. **Archive the files:**
   ```bash
   tar -czf /secure/backups/clinic_files_$(date +%Y%m%d_%H%M).tar.gz \
     -C /path/to/clinic-billing storage/app/private storage/app/public
   ```
3. **Store the backups off the server**, encrypted, with permissions `600`. Keep them out of git. Put the backup folder in `.gitignore` if it is inside the project (PLAN section 11 uses `storage/app/backups/`).
4. **Verify each backup by restoring it into a throwaway database.** Never restore over the live database to test.
   ```bash
   mysql -u root -p -e "CREATE DATABASE restore_check_20261118 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   gunzip -c /secure/backups/clinic_billing_20261118_0200.sql.gz | mysql -u root -p restore_check_20261118
   ```
   Then check that the restore is complete:
   - the table count matches the live database (`information_schema.tables`),
   - row counts for `patients`, `invoices`, `payments` and `visits` match the live database (within the time since the backup),
   - the last rows look right (for example the latest receipt number).

   Finally drop the throwaway database. Confirm the name is `restore_check_...` before dropping it:
   ```bash
   mysql -u root -p -e "DROP DATABASE restore_check_20261118"
   ```
5. **Repeat the restore test regularly** (for example monthly) with the file archive too.

**Restoring into production** (only when needed):
1. Take a fresh backup of the current state first, even if it is broken.
2. Put the site into maintenance mode: `php artisan down`.
3. Restore the database into the production database name. Restore the files from the archive.
4. Run `php artisan config:cache`, `route:cache`, `view:cache`, then `php artisan up`.
5. Check the smoke test (section 14).

## 11. Per-clinic subdomains (`ResolveTenantHost`)

- Set `BASE_DOMAIN=yourapp.com` in `.env`.
- Create wildcard DNS (`*.yourapp.com`) and a wildcard TLS certificate.
- Point the web server's virtual host for `*.yourapp.com` at the same application root, and pass the `Host` header through unchanged.
- The `ResolveTenantHost` middleware maps `clinicname.yourapp.com` to that clinic. Only its own people may sign in there. The bare domain stays the neutral front door, and staff also sign in there.
- Subdomains are made from the clinic name or typed by the platform owner (README).
- Test one subdomain with `curl -I https://clinicname.yourapp.com/login` after setup (**verify** the response).

## 12. Specialty review before go-live (required)

Existing organizations were given specialties by usage-based backfill, not by a human decision (PLAN 5.1). Before go-live, a super admin must review every clinic.

1. Run the report on the production database after the migrations:
   ```bash
   php artisan specialty:backfill-report
   ```
   **verify** the options, output and where the report is written.
2. Sign in as the platform owner and open **`/platform/specialty-review`**.
3. For each clinic in **`pending_review`**: check the suggested specialties against how the clinic actually works, then confirm, change or disable them. Dental stays available until a super admin confirms (PLAN section 14, decision 1).
4. Do not open a clinic to patients while it is still `pending_review`. Unreviewed organizations keep the legacy modules (PLAN 16.1), so nothing is hidden or removed from them automatically.
5. Record who reviewed each clinic and when (**verify** where the review is recorded).

## 13. Rollback plan

**Read this before the deployment.** The facts below come from PLAN section 9b.

**Principle.** A database rollback is only safe before real use. After real use, the only recovery is restoring the backup taken before the deployment (section 10), and then re-entering the data recorded after that backup.

**Migrations and their rollback limits**

| Migration | What is lost or changed | Rollback limit |
| --- | --- | --- |
| `2027_01_01_100001` drops `users.locale` and `patient_accounts.locale` | Each login's remembered language (`en`, `ta`, `hi`). No business data. | **The old values cannot be recovered.** `migrate:rollback` re-adds both columns **empty**. Real recovery = restore the pre-migration backup. The schema is reversible, the data is not. |
| `2027_01_01_100002` brand accent | Nothing is deleted. A copy is made into `brand_accent`. The old `site_theme` and `site_theme_history` rows are kept, unread. | Rollback deletes only `brand_accent`. Fully reversible. |
| `2027_01_02_100001` `setup_state` | An update marking the placeholder | Rollback drops the column: the flag is lost (harmless). |
| `2027_01_02_100002` specialties and backfill | Inserts only; nothing is disabled on the way up. | Rollback drops `organization_specialties`, `primary_specialty` and `specialty_state`: **specialty choices and review confirmations made after the migration are lost.** Recovery = backup. |
| `2027_01_05_100001` to `100003` inventory returns, and the category rename | The new tables are empty on the way up. The category label of an untouched default expense category is renamed. | Rollback drops the new tables and columns: **everything recorded in them after go-live is lost.** The category rename is reversed only where the name is still the new one. |
| `2027_01_04_100001` and `100002` consultations and therapy | Nothing on the way up. | Rollback drops `visit_consultations`, `therapy_plans` and `therapy_sessions`: **everything recorded after go-live is lost.** |

Also note: the pre-existing migration `2026_10_25_100300_allow_shared_patient_phone` has a `down()` that re-adds a unique index on `patients.phone`. It **fails if two patients share a phone**, which is normal after the app has run (PLAN 9b).

**What this means in practice**
- **Do not use `php artisan migrate:rollback` after real use.** It loses data in the new tables and specialty decisions, and it cannot restore the old language preferences. After real use, rollback means restoring a backup.
- **Code rollback alone is not enough.** The previous release reads the `locale` columns and the old theme settings. Rolling back code without the database will break it. Roll back the database from a backup, then deploy the previous release.
- **Before go-live (no real use yet),** a `migrate:rollback` on a fresh copy is acceptable for testing. Test it on a restored copy, never on the production database.

## 14. Deployment steps and smoke test

**Each deploy (including upgrades):**
1. Take a database and file backup (section 10), and check that it is complete.
2. Put the site into maintenance mode: `php artisan down`.
3. Deploy the new code, then `composer install --no-dev --optimize-autoloader`.
4. Run the migrations: `php artisan migrate --force`.
5. If the release adds permissions, run `php artisan db:seed --class=RolesAndPermissionsSeeder --force` (**verify** for each release; the README's upgrade steps list the permissions added in earlier phases).
6. Clear and rebuild the caches: `php artisan cache:clear`, then `php artisan config:cache`, `php artisan route:cache`, `php artisan view:cache`. Run `php artisan queue:restart`.
7. Bring the site back: `php artisan up`.
8. Run the smoke test below.

**Smoke test after the deployment:**
- [ ] `https://yourdomain` loads with a valid certificate. HTTP redirects to HTTPS. The HSTS header is present (`curl -I`).
- [ ] `.env` and `storage/` are not web-accessible (404).
- [ ] An error page shows no stack trace (`APP_DEBUG=false`).
- [ ] The platform owner signs in and lands on Customers.
- [ ] The placeholder "My Clinic" shows **Setup pending** on a fresh install. (Do not add test records to it.)
- [ ] A real clinic signs in, the dashboard loads, and the clinic logo and brand accent colour show (Settings, Branding).
- [ ] A test bill is created and paid, and the receipt prints with the ₹ symbol (use a test clinic, not the placeholder).
- [ ] The reports page opens and the Excel and PDF exports download.
- [ ] Finance: the P&L and the inventory reconciliation report open (if inventory is used).
- [ ] The public website pages `/`, `/treatments`, `/contact`, `/sitemap.xml` and `/robots.txt` return 200. An enquiry from the website form creates an enquiry, not a patient. Delete the test enquiry afterwards.
- [ ] A clinic subdomain shows its own login page (section 11), if `BASE_DOMAIN` is set.
- [ ] `php artisan schedule:list` shows the jobs, and the cron line runs them (check the output or the last run; **verify** how the server records runs).
- [ ] The queue worker is running (Supervisor status).
- [ ] A test e-mail is delivered (`MAIL_MAILER` is not `log`). **verify** how to send one, since no test command is documented.
- [ ] The Razorpay webhook URL answers (section 10). Test payments only in Razorpay's test mode (**verify** the keys in use).
- [ ] The first night's backup has been written and restored into a throwaway database.
- [ ] Every clinic has been reviewed in `/platform/specialty-review` (section 12).
- [ ] `storage/logs` shows no new errors.

## 15. Razorpay setup (online subscription payments)

Leave all three keys blank to hide the "Pay online" buttons.

1. In the Razorpay dashboard, copy the key id and key secret. Use test keys first (**verify** which mode the account is in).
2. Set `RAZORPAY_KEY_ID` and `RAZORPAY_KEY_SECRET` in `.env`. The secret is server-side only and must never be published.
3. Add a webhook in Razorpay with the URL **`https://yourdomain/webhooks/razorpay`**, subscribed to the events **`payment.captured`** and **`order.paid`**.
4. Copy the webhook secret that Razorpay shows into `RAZORPAY_WEBHOOK_SECRET`. The two must match, or the webhook is rejected (**verify** the behaviour).
5. Online payments are confirmed twice (the browser reports it, and the webhook does too) and counted once (README).

## 16. MySQL validation on the exact production version

The test suite runs on SQLite, which does not check MySQL-specific behaviour. The README records that row locks (`SELECT ... FOR UPDATE`) in appointments, stock, dental billing, payroll and expenses are verified by code review only. The local validation in PLAN section 14 was done on a local MySQL server. The result must be repeated on the **exact production MySQL 8 version**.

Procedure (on a non-production server or a throwaway database, never on the production database):
1. Create a throwaway database, named `zz_clinic_validation_<date>`, and confirm its name and host before each step.
2. Point the run at it with environment variables in the shell only (`DB_CONNECTION=mysql DB_DATABASE=zz_clinic_validation_<date> ...`). Do not change the production `.env`. **verify** that `phpunit.xml` does not override these values (the README suggests editing `phpunit.xml`; do not commit that change).
3. Run the fresh migration path, then the test suite against MySQL.
4. Run the upgrade path and the rollback check described in PLAN section 9b, and record the results.
5. Drop the throwaway database after confirming its name.
6. Record the MySQL version (`SELECT VERSION();`) with the results. **verify** where results are kept (`docs/transformation/MIGRATIONS_CHECK.md` is named in PLAN 9b).

## 17. Known limits to remember

- Not a hospital management system: no pharmacy stock, lab orders or ward management.
- Supplier payments are not tracked. A purchase return cannot be edited or cancelled (record a correction as a stock adjustment).
- Refunds are handled outside the application.
- The app is English only. PDFs are English only.
- Destructive changes and their limits are in section 13.
