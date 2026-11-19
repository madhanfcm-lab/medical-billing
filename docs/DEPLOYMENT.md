# Production deployment checklist

For a Laravel 12, PHP 8.2+, MySQL 8 installation of Clinic Billing.

**This document describes steps only. Nothing in it has been run, and no deployment is performed by writing or reading it.**
Facts below were checked against the repository; the file that confirms each one is cited in brackets. Steps that depend on the production server itself are written as checks for the operator to run.

Related documents:
- `docs/transformation/PLAN.md` (sections 4, 9, 9b, 11, 14, 16): placeholder clinic, migrations, destructive changes, rollback limits.
- `docs/phase-a3-inventory-accounting.md`, `docs/phase-b1-consultations.md`.
- `docs/mysql-validation.md` and `docs/transformation/MYSQL_GATE.md` (the MySQL validation already run on a local server, and the procedure used; see section 16).

## 0. Ground rules

- Never run a migration, seeder or reset against a database you have not identified by name and host.
- Never regenerate `APP_KEY` on an installation that has data.
- Never commit `.env`, database dumps, or `storage/app/private` to git. `.gitignore` covers `.env` and `/storage/*.key`. `storage/app/.gitignore` ignores everything under `storage/app/` except `private/` and `public/`, and `storage/app/private/.gitignore` ignores the contents of `private/`. So `storage/app/backups/` and `storage/app/private` are ignored too. The root `.gitignore` does **not** cover `*.sql` or `*.sql.gz` dump files, so keep dumps outside the project folder, as section 10 does.
- Do not run `DemoDataSeeder` on a production database.

## 1. Server requirements

- Linux server with Nginx or Apache. The web root must be the `public/` directory only. The application folder must not be web-accessible.
- HTTPS certificate. For per-clinic subdomains, a wildcard certificate.
- PHP 8.2 or newer with the extensions `pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`, `xml` (README, Quick start).
- Composer 2.
- MySQL 8 with the `utf8mb4` character set. Use the exact production MySQL 8 minor version for the final validation (section 16).
- Writable directories for the application user: `storage/` and `bootstrap/cache/`.
- A cron entry for the Laravel scheduler, and a process manager (for example Supervisor) for the queue worker.
- Outbound HTTPS to the front-end CDNs used by the pages (Bootstrap, jQuery, DataTables, Select2, SweetAlert2, Toastr, Chart.js, FullCalendar, fonts), unless they are vendored locally (README, "Offline use"). Outbound HTTPS to Razorpay if online payments are used.
- An SMTP server if e-mail is used (`MAIL_MAILER=smtp`).
- Server timezone does not change when jobs run. `config/app.php` sets PHP's default timezone from `APP_TIMEZONE`, and `routes/console.php` sets no other schedule timezone, so schedule times are read in `APP_TIMEZONE`. The cron line runs every minute, so the server clock only affects timestamps in the shell and logs.

## 2. Environment variables

Copy `.env.example` to `.env` and set every value below. Keep `.env` readable only by the deployment user (`chmod 600 .env`).

**Secret** means the value must never be shared, committed or put in a ticket. Store it in a password manager or your secret store.

| Variable | `.env.example` value | Production value and notes | Secret |
| --- | --- | --- | --- |
| `APP_NAME` | `"Clinic Billing"` | Name shown in the app and in e-mail | no |
| `APP_ENV` | `local` | **`production`**. Also decides the demo-style fallback password of the platform owner seeder (see `SUPER_ADMIN_PASSWORD`) | no |
| `APP_KEY` | blank | Generated once with `key:generate` (section 3). Never change it on an installation with data | **yes** |
| `APP_DEBUG` | `true` | **`false`**. Debug mode shows stack traces | no |
| `APP_URL` | `http://localhost` | Your real `https://` address | no |
| `APP_TIMEZONE` | `Asia/Kolkata` | Keep. All "today" and date logic uses this, and so do the scheduled times | no |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE` | `en` | Keep `en` (the app is English only) | no |
| `APP_FAKER_LOCALE` | `en_US` | Only used by fake data in tests. No production effect | no |
| `APP_MAINTENANCE_DRIVER` | `file` | Keep `file` unless you use a shared store | no |
| `APP_MAINTENANCE_STORE` | commented | Only if `APP_MAINTENANCE_DRIVER=cache` | no |
| `PHP_CLI_SERVER_WORKERS` | commented | Development only (`php artisan serve`). Ignore in production | no |
| `BCRYPT_ROUNDS` | `12` | Keep, or raise. Affects login time | no |
| `LOG_CHANNEL`, `LOG_STACK`, `LOG_DEPRECATIONS_CHANNEL` | `stack`, `single`, `null` | Keep. With `LOG_STACK=single` the log is one file, `storage/logs/laravel.log`, and nothing rotates it (`config/logging.php`). For daily files kept 14 days (`LOG_DAILY_DAYS`), set `LOG_STACK=daily`, or rotate the single file with logrotate | no |
| `LOG_LEVEL` | `debug` | **Change to `warning` or `error`** to keep logs quiet and avoid recording personal data | no |
| `DB_CONNECTION` | `mysql` | `mysql` | no |
| `DB_HOST`, `DB_PORT` | `127.0.0.1`, `3306` | Your MySQL host and port | no |
| `DB_DATABASE` | `clinic_billing` | Production database name. Confirm it before any command | no |
| `DB_USERNAME` | `clinic_billing_app` | **Create a dedicated user** with privileges on this database only. Do not use root | no |
| `DB_PASSWORD` | blank | Password of that user | **yes** |
| `SESSION_DRIVER` | `database` | Keep. Uses the `sessions` table from the first migration | no |
| `SESSION_LIFETIME` | `120` | Minutes. Adjust to your clinic's policy | no |
| `SESSION_ENCRYPT` | `false` | Keep `false` unless you decide on encryption before the first go-live. Do not switch it on a running system without first testing sign-in there (`config/session.php`) | no |
| `SESSION_PATH`, `SESSION_DOMAIN` | `/`, `null` | Keep unless you have a specific reason | no |
| `SESSION_SECURE_COOKIE` | not in `.env.example` | Set **`true`** when serving over HTTPS (README, section 8). Read as `secure` in `config/session.php`; unset, the session cookie is not marked Secure | no |
| `BROADCAST_CONNECTION` | `log` | Keep (no broadcasting is configured: no `ShouldBroadcast` class exists) | no |
| `FILESYSTEM_DISK` | `local` | Keep | no |
| `QUEUE_CONNECTION` | `database` | Keep. Run a queue worker (section 7) | no |
| `CACHE_STORE` | `database` | Keep. Needs the `cache` and `cache_locks` tables, created by `php artisan migrate` (`0001_01_01_000001_create_cache_table.php`) | no |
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
| `SUPER_ADMIN_EMAIL` | blank | Your platform owner e-mail. Optional: `clinic:make-owner` is the normal route (section 4). When set, `db:seed` creates that platform owner if the e-mail does not exist yet (`AdminUserSeeder`, run by `DatabaseSeeder`) | no |
| `SUPER_ADMIN_PASSWORD` | blank | Platform owner password for the seeder path. **Blank with `APP_ENV=production`**: a random password is generated and printed once. **Blank in any other `APP_ENV`**: the seeder uses the published demo password `Admin@12345`, and does not print it. So set `APP_ENV=production` before seeding, or set this value | **yes** (if set) |
| `ALLOW_SIGNUP` | `false` | `false` unless clinics may register themselves at `/start` | no |
| `DEFAULT_BRANCH_LIMIT` | `1` | Branches a new clinic starts with | no |
| `TRIAL_DAYS` | `14` | Trial length for new clinics | no |
| `PRICE_PER_BRANCH` | `0` | Your price per branch per month, in rupees | no |
| `SUPPORT_CONTACT` | blank | Shown to lapsed clinics | no |
| `PLATFORM_NAME` | `"Your Company Name"` | Your company name, printed on subscription invoices | no |
| `PLATFORM_ADDRESS`, `PLATFORM_GSTIN` | blank | Your details for invoices | no |
| `PLATFORM_GST_PERCENT` | `0` | GST rate if your price includes GST | no |
| `PAYMENT_INSTRUCTIONS` | blank | Shown to customers who pay you directly | no |
| `RAZORPAY_KEY_ID` | blank | Razorpay key id. Blank hides the "Pay online" buttons (section 15) | no (identifier) |
| `RAZORPAY_KEY_SECRET` | blank | Razorpay key secret | **yes** |
| `RAZORPAY_WEBHOOK_SECRET` | blank | Secret set on the Razorpay webhook | **yes** |
| `HOST_SEPARATION` | `false` (on automatically when `APP_ENV=production`) | Each surface answers only on its own host (see `HOST_*`). Set `true` explicitly in production | no |
| `HOST_MARKETING`, `HOST_APP`, `HOST_ADMIN` | `yourproduct.localhost`, `app.` and `admin.` of it | Bare host names (no scheme or port): marketing site and Coming soon page; clinic sign-in, staff app, patient portal, REST API and Razorpay webhook; platform panel. Replace the placeholders with your real hosts | no |
| `PATH_SITES` | `true` | `/clinicname/login` addresses next to the subdomains | no |
| `GATE_DB_USERNAME`, `GATE_DB_PASSWORD` | blank | Test tooling only (`scripts/mysql-gate`), a login limited to databases named `zz_clinic_gate_*`. Not needed on a production server | **yes** |
| `BASE_DOMAIN` | blank | Per-clinic subdomains, for example `yourapp.com` (section 11). Blank disables them | no |
| `REQUIRE_EMAIL_VERIFICATION` | `false` | `true` if self-signed-up clinics must confirm their e-mail. Needs working `MAIL_*` | no |

Keys the code reads but that are **not** in `.env.example` (names and defaults from `config/`):
- `SESSION_SECURE_COOKIE`: see above.
- `RECORDS_DISK` (default `local`, which is `storage/app/private`) and `RECORDS_MAX_UPLOAD_KB` (default `10240`): clinical file storage (`config/records.php`; section 9).
- `API_TOKEN_TTL_DAYS` (30), `API_MAX_TOKENS_PER_USER` (10), `API_RATE_LIMIT` (120 per token), `API_RATE_LIMIT_IP` (300 per IP), `API_LOGIN_ATTEMPTS` (5 per e-mail), `API_LOGIN_ATTEMPTS_IP` (20 per IP): REST API limits (`config/api.php`). Optional.
- `PAYROLL_LEAVE_IS_PAID` (true), `PAYROLL_UNMARKED_DAYS_PAID` (true): payroll behaviour (`config/payroll.php`). Optional.

Secrets in this list: `APP_KEY`, `DB_PASSWORD`, `REDIS_PASSWORD` (if used), `MAIL_USERNAME`, `MAIL_PASSWORD`, `ADMIN_PASSWORD` (if set), `SUPER_ADMIN_PASSWORD` (if set), `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET`.

The `.env.example` values that must not reach production unchanged: `APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://localhost`, `DB_USERNAME=root`, `LOG_LEVEL=debug`, `MAIL_MAILER=log`, `MAIL_FROM_ADDRESS=hello@example.com`.

After editing `.env`, run `php artisan config:clear` and then `php artisan config:cache`. The application reads configuration through `config()`, so cached config must be rebuilt after any change.

## 3. First install (empty database)

Each step is one command. Run them from the application folder as the application user.

1. **Create the database and a dedicated user.** Use a long random password kept in your password manager. Do not put it in shell history.
   ```bash
   mysql -u root -p -e "CREATE DATABASE clinic_billing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   mysql -u root -p -e "CREATE USER 'clinic_app'@'127.0.0.1' IDENTIFIED BY 'REPLACE_WITH_STRONG_PASSWORD'; GRANT ALL PRIVILEGES ON clinic_billing.* TO 'clinic_app'@'127.0.0.1';"
   ```
   Create the user for the host that `DB_HOST` in `.env` uses. `.env.example` uses `127.0.0.1`, so the command above does that. MySQL treats `'clinic_app'@'localhost'` and `'clinic_app'@'127.0.0.1'` as different accounts, so if `DB_HOST` is `localhost`, create the user for `localhost` instead.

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

5. **Create the tables.** This also creates the `cache`, `jobs` and `sessions` tables.
   ```bash
   php artisan migrate --force
   ```

6. **Create roles and permissions** (no demo data, no admin).
   ```bash
   php artisan db:seed --class=RolesAndPermissionsSeeder --force
   ```
   Running `php artisan db:seed --force` without a class runs `DatabaseSeeder`, which runs `RolesAndPermissionsSeeder` and then `AdminUserSeeder`. `AdminUserSeeder` creates the platform owner when `SUPER_ADMIN_EMAIL` is set, and a clinic admin when `ADMIN_EMAIL` is set (section 6). Using `--class=RolesAndPermissionsSeeder` as above creates neither.

7. **Create the platform owner login** (section 4).
   ```bash
   php artisan clinic:make-owner you@yourcompany.com
   ```

8. **Storage link (optional).** The clinic logo is served by the application itself (`/brand/logo`, through `BrandController`, which reads the `public` disk). So the logo does not need this step. `composer setup` runs it anyway. It creates `public/storage`, which `.gitignore` excludes. To create it:
   ```bash
   php artisan storage:link
   ```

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

**Platform owner.** `php artisan clinic:make-owner you@yourcompany.com` asks for a password at a hidden prompt. Press Enter at the prompt to generate a 14-character password, which is shown once. The password must be at least 8 characters. Do not pass `--password=...` on the command line, because it ends up in the shell history. Running the command again for an e-mail that is already a platform owner resets that owner's password. It refuses an e-mail that belongs to a clinic login (`app/Console/Commands/MakePlatformOwner.php`). The platform owner belongs to no clinic and cannot open any clinic's data directly. Sign in and you are sent to **Customers** (`/platform/organizations`).

**The placeholder clinic.** A fresh install has one organization named "My Clinic" with one branch, "Main Branch". The application marks it as a **placeholder** (`setup_state = placeholder`), shows a **"Setup pending"** badge, and excludes it from customer counts, revenue, subscription reminders and overdue handling (PLAN section 4).

**Set up the first clinic.** On Customers, open the placeholder and press **"Set up this clinic"**. The form asks for:
- the clinic name,
- the primary specialty (the form options are listed on the platform panel's new-customer screen),
- the branch details,
- the first clinic admin (name, e-mail, password).

This renames the organization, sets the specialty, applies the specialty presets (departments, services with starting fees, inventory categories), creates the clinic admin, and marks the clinic `configured`.

**Warnings:**
- The placeholder becomes `configured` **permanently** as soon as it holds any evidence: one patient, visit, invoice, a changed setting, a second branch, an API token, a paid subscription, and so on (PLAN section 4). **Do not use the placeholder to test the system.** Use a real clinic, or create a second organization for tests.
- Creating a second organization is also possible. It becomes `configured` automatically if it has evidence, and otherwise stays a placeholder until set up.
- The clinic admin should then fill in *Settings* (name, address, GSTIN, prefixes) **before the first invoice**, add the real staff under *Users*, and sign in with their own password.

## 5. Platform owner login and support mode

- Use the platform owner login only to manage customers. To help a clinic, use **"Sign in as this clinic"** (support mode). It is logged and shows a banner.
- Keep the platform owner e-mail and password separate from any clinic login.

## 6. Admin account behaviour (`ADMIN_EMAIL`, `ADMIN_PASSWORD`)

- **No clinic admin is created unless `ADMIN_EMAIL` is set.** A blank `ADMIN_EMAIL` (the `.env.example` default) creates none.
- **With `ADMIN_EMAIL` set**, `AdminUserSeeder` creates that clinic admin. Run `php artisan db:seed --class=AdminUserSeeder --force` after the roles seeder. It needs the `admin` role to exist, so the roles seeder must run first. The new user is stamped with the **first organization by id**, which on a fresh install is the placeholder "My Clinic", because no request is signed in when the seeder runs (`BelongsToOrganization`, `CurrentBranch::organizationWriteId`). The seeder also runs the platform-owner step for `SUPER_ADMIN_EMAIL`.
- **With `ADMIN_PASSWORD` blank**, a random password is generated and **printed once in the seeder output**. Copy it into your password manager at once. It is not stored anywhere readable.
- **With `ADMIN_PASSWORD` set**, that password is used. Use a strong password.
- Re-running the seeder never overwrites an existing password (`AdminUserSeeder::createAdmin`).
- The demo logins exist only after `DemoDataSeeder` runs. It uses `ADMIN_EMAIL` for its admin when that is set; otherwise the demo admin is `admin@clinic.test` with `Admin@12345`. The other demo logins use `Demo@12345`. Never run `DemoDataSeeder` in production, and never use these passwords.
- The first clinic can also get its admin from **Set up this clinic** (section 4). You do not need `ADMIN_EMAIL` for that.

## 7. Scheduler and queue worker

**Scheduler.** Add one cron line for the application user:
```cron
* * * * * cd /path/to/clinic-billing && php artisan schedule:run >> /dev/null 2>&1
```

Scheduled jobs (`routes/console.php`, times in `APP_TIMEZONE`):

| Time | Command | What it does |
| --- | --- | --- |
| 00:10 | `emi:mark-overdue` | Flags unpaid EMI instalments past their due date as Overdue |
| 00:15 | `followups:mark-missed` | Marks scheduled follow-ups from before today as Missed |
| 00:20 | `expenses:generate-recurring` | Creates due recurring expenses (as "submitted") for approval. Idempotent |

Run `php artisan schedule:list` on the server to see the schedule as the server reads it. Missed nights are not critical: lists and the dashboard calculate overdue status live (README).

**Queue worker.** `QUEUE_CONNECTION=database`. At this release the application queues no work: no class implements `ShouldQueue`, mail is sent synchronously (`SubscriptionService`), and the `AppointmentActivity` event has no listeners yet. The worker therefore has nothing to do today. Run it anyway, so that a later release that queues work is processed. Under Supervisor:
```ini
[program:clinic-billing-queue]
command=php /path/to/clinic-billing/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=deploy
autostart=true
autorestart=true
stopwaitsecs=3600
```
After every deploy, run `php artisan queue:restart`. The `jobs` and `failed_jobs` tables come from the migrations (`0001_01_01_000002_create_jobs_table.php`), so `php artisan migrate` creates them. Do not run `php artisan queue:table`: it only writes a new migration file.

## 8. HTTPS, HSTS and cookies

- Serve the site only over HTTPS. Redirect HTTP to HTTPS at the web server.
- Set `APP_URL` to the `https://` address.
- Set `SESSION_SECURE_COOKIE=true` (README, section 8).
- Send the HSTS header from the web server. The application does not send it (there is no `Strict-Transport-Security` header in the code), so check it after setup with `curl -I https://yourdomain`. For example, in Nginx:
  ```nginx
  add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
  ```
  `includeSubDomains` applies to every subdomain, including clinic subdomains (section 11). They must all be on HTTPS (the wildcard certificate covers this). Add `preload` only after you have confirmed that every subdomain is on HTTPS.
- Do not enable HSTS with a long `max-age` until the certificate renewal is automated and tested.

## 9. Storage and clinical files

- **Document root is `public/`.** Nothing else in the application folder may be web-accessible. Check with `curl -I https://yourdomain/.env` and `curl -I https://yourdomain/storage/app/private/` (both should return 404).
- **Private disk.** Clinical, expense and dental files live on the private disk under `storage/app/private` (README, upgrade step 5). The web server must not serve it. Patient documents use the disk named by `RECORDS_DISK` (`config/records.php`). Its default, `local`, is `storage/app/private`. The other configured disks are `public`, which is publicly served and must never hold records, and `s3` (`config/filesystems.php`). Every document is read from the one configured disk, so do not change `RECORDS_DISK` after uploads exist unless you move the files too. Expense receipts always use `local` (`ExpenseService::DISK`), whatever `RECORDS_DISK` says.
- **Public files.** The clinic logo is stored on the `public` disk, under `storage/app/public` (`config/filesystems.php`, `SettingsController`). The application serves them through its own routes, so the public disk holds no private data.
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
3. **Store the backups off the server**, encrypted, with permissions `600`. Keep them out of git, and keep them outside the project folder: `.gitignore` has no rule for `*.sql.gz`. (PLAN section 11 uses `storage/app/backups/` for the reset-time dump, which the nested `storage/app/.gitignore` ignores.)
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
- The `ResolveTenantHost` middleware maps `clinicname.yourapp.com` to that clinic (the clinic's `subdomain` column). Only its own people may sign in there. The bare domain stays the neutral front door, and staff also sign in there.
- Subdomains are made from the clinic name or typed by the platform owner (README).
- Test one subdomain with `curl -I https://clinicname.yourapp.com/login` after setup. A clinic whose subdomain exists answers `200` with its own login page. An address with no clinic answers `404` ("There is no clinic at this address").

## 12. Specialty review before go-live (required)

Existing organizations were given specialties by usage-based backfill, not by a human decision (PLAN 5.1). Before go-live, a super admin must review every clinic.

1. Run the report on the production database after the migrations:
   ```bash
   php artisan specialty:backfill-report
   ```
   The command takes no options. It is read-only: it prints a count line and one table row per clinic still in `pending_review`, with the evidence the backfill found, to the terminal. It writes no file and changes nothing. To keep a copy, redirect the output, for example `php artisan specialty:backfill-report > /secure/reports/specialty-review.txt`.
2. Sign in as the platform owner and open **`/platform/specialty-review`**.
3. For each clinic in **`pending_review`**: check the suggested specialties against how the clinic actually works, then confirm, change or disable them. Dental stays available until a super admin confirms (PLAN section 14, decision 1).
4. Do not open a clinic to patients while it is still `pending_review`. Unreviewed organizations keep the legacy modules (PLAN 16.1), so nothing is hidden or removed from them automatically.
5. Each review is recorded in the database. The organization's `specialty_state` becomes `confirmed` and its `primary_specialty` is set (`organizations`). Its enabled specialties are in `organization_specialties`, with `source = review` and `changed_by` set to the reviewer's user id. A `platform_activities` row (event `specialties_changed`, with the old and new values and the user id) is also written (`SpecialtyService::review` and `update`). To see who reviewed each clinic and when, read the `platform_activities` table.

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
5. If the release adds permissions, run `php artisan db:seed --class=RolesAndPermissionsSeeder --force`. Check the release notes for new permissions (the README's upgrade steps list those added in earlier phases). This seeder re-syncs the built-in **Admin, Receptionist and Doctor** roles to the defaults in its code, so any permission changed on those three roles in the database is reset. Permissions the seeder adds are created with `findOrCreate` and are safe to re-run.
6. Clear and rebuild the caches: `php artisan cache:clear`, then `php artisan config:cache`, `php artisan route:cache`, `php artisan view:cache`. Run `php artisan queue:restart`.
7. Bring the site back: `php artisan up`.
8. Run the smoke test below.

**Smoke test after the deployment:**
- [ ] `https://yourdomain` loads with a valid certificate. HTTP redirects to HTTPS. The HSTS header is present (`curl -I`).
- [ ] `.env` and `storage/` are not web-accessible (404).
- [ ] An error page shows no stack trace (`APP_DEBUG=false`).
- [ ] The platform owner signs in and lands on Customers.
- [ ] The placeholder "My Clinic" shows **Setup pending** on a fresh install. (Do not add test records to it.)
- [ ] A real clinic signs in, the dashboard loads, and the clinic logo and brand accent colour show (Settings, *Branding: pictures and colour*).
- [ ] A test bill is created and paid, and the receipt prints with the ₹ symbol (use a test clinic, not the placeholder).
- [ ] The reports page opens and the Excel and PDF exports download.
- [ ] Finance: the P&L and the inventory reconciliation report open (if inventory is used).
- [ ] The bare address `/` shows the Coming soon page, a clinic's `/clinicname` redirects to its sign-in, and the marketing host serves its pages, `/sitemap.xml` and `/robots.txt`. An enquiry logged by staff creates an enquiry, not a patient. Delete the test enquiry afterwards.
- [ ] A clinic subdomain shows its own login page (section 11), if `BASE_DOMAIN` is set.
- [ ] `php artisan schedule:list` shows the jobs, and the cron line runs them. The cron line sends output to `/dev/null`, so runs are not logged. Check that the effects happened (for example, overdue EMI instalments are marked Overdue after 00:10), or change the cron line to append to a log file.
- [ ] The queue worker is running (Supervisor status).
- [ ] A test e-mail is delivered (`MAIL_MAILER` is not `log`). The application has no test-mail command. Use either of two routes that send mail: sign up at `/start` with a test address (requires `ALLOW_SIGNUP=true`; the new admin gets a verification e-mail), or record a subscription payment for a **test clinic** (its admin gets the payment receipt; `SubscriptionService::emailReceipt`).
- [ ] The Razorpay webhook URL answers (section 15). `curl -i -X POST https://yourdomain/webhooks/razorpay` with no signature returns `400 Invalid signature`, which shows the route is live and the signature check works. Test payments only with Razorpay test keys (section 15).
- [ ] The first night's backup has been written and restored into a throwaway database.
- [ ] Every clinic has been reviewed in `/platform/specialty-review` (section 12).
- [ ] `storage/logs` shows no new errors.

## 15. Razorpay setup (online subscription payments)

Leave all three keys blank to hide the "Pay online" buttons.

1. In the Razorpay dashboard, copy the key id and key secret. Start with test keys. Razorpay sets the mode in its dashboard; the application does not check it and uses whatever keys are configured (`RazorpayGateway`).
2. Set `RAZORPAY_KEY_ID` and `RAZORPAY_KEY_SECRET` in `.env`. The secret is server-side only and must never be published.
3. Add a webhook in Razorpay with the URL **`https://yourdomain/webhooks/razorpay`**, subscribed to the events **`payment.captured`** and **`order.paid`**. Those are the only two events the application acts on (`RazorpayWebhookController`).
4. Copy the webhook secret that Razorpay shows into `RAZORPAY_WEBHOOK_SECRET`. The two must match. A webhook signed with a different secret, or with `RAZORPAY_WEBHOOK_SECRET` blank, is refused with `400 Invalid signature` and nothing is recorded (`RazorpayGateway::webhookSignatureIsValid`).
5. Online payments are confirmed twice (the browser reports it, and the webhook does too) and counted once (README).

## 16. MySQL validation on the exact production version

The test suite runs on SQLite, which ignores row locks (`SELECT ... FOR UPDATE`). The repository already holds a MySQL validation, run on a **local** MySQL server (version 26.7, Homebrew build) and recorded in `docs/mysql-validation.md` and `docs/transformation/MYSQL_GATE.md`. It covered:
- the fresh-install migrations and an upgrade from the previous schema, with a rollback check;
- the full test suite on MySQL;
- parallel-process checks of stock, payroll, billing, consultations and patient registration, which SQLite cannot run.

That run found MySQL-only defects, which were fixed. One of them (concurrent reversal of one stock usage) was fixed in commit `d753c60`, and the re-run that the gate document expects after that fix is not recorded in the repository. The validation has **not** been run on the production MySQL 8 minor version. Repeat it there with the procedure below.

Procedure (on a non-production server or a throwaway database, never on the production database):
1. Create a throwaway database named `zz_clinic_gate_<yyyymmddhhmmss>`, utf8mb4 / utf8mb4_unicode_ci, and confirm its name and host before each step. `scripts/mysql-gate/gate.sh create` does this and prints the name. The driver reads its connection details from the `.env` of the checkout it runs in, so run it from a checkout whose `.env` points at the non-production MySQL server, and whose account can create databases.
2. Do not rely on shell variables alone. `phpunit.xml` sets `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:`. Use the MySQL configuration `phpunit-mysql-gate.xml` instead. It forces `DB_CONNECTION=mysql`, and its bootstrap (`scripts/mysql-gate/bootstrap.php`) refuses any database not named `zz_clinic_gate_<14-digit timestamp>`. `scripts/mysql-gate/gate.sh phpunit <db>` runs the suite that way. Do not change the production `.env`, and do not commit any change to `phpunit.xml`.
3. Run the fresh migration path, then the test suite against MySQL.
4. Run the upgrade path and the rollback check described in PLAN section 9b, and record the results.
5. Drop the throwaway database after confirming its name (`scripts/mysql-gate/gate.sh drop <db>`).
6. Record the MySQL version (`SELECT VERSION();`) with the results, in `docs/mysql-validation.md` or `docs/transformation/MYSQL_GATE.md`. The file `MIGRATIONS_CHECK.md` named in PLAN does not exist in the repository.

## 17. Known limits to remember

- Not a hospital management system: no pharmacy stock, lab orders or ward management.
- Supplier payments are not tracked. A purchase return cannot be edited or cancelled (record a correction as a stock adjustment).
- Refunds are handled outside the application.
- The app is English only. PDFs are English only.
- Destructive changes and their limits are in section 13.
