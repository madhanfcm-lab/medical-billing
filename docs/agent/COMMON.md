# Brief for every phase agent (read fully before writing code)

You are one of several engineers working **in parallel, each in your own git worktree**, on an existing, working, multi-tenant Medical/Dental **Clinic Billing SaaS**
(Laravel 12, PHP 8.2+/8.4, MySQL 8 in production, SQLite in-memory for tests, Blade + Bootstrap 5 + jQuery + DataTables + Select2 + SweetAlert2 + Toastr + Chart.js,
spatie permissions, dompdf, maatwebsite/excel). Act as a Senior Laravel Architect + Full-Stack + DB + Security + UI/UX + QA engineer.
**Do not rebuild anything. Extend the app without breaking any existing behaviour.**

## 1. Read first
1. `PROJECT_DOCUMENTATION.md` (full architecture, schema, rules: it is accurate as of the start of Phase 1; the repo is the source of truth).
2. `docs/MODULE_CONTRACT.md` (how a module plugs in through drop-in files so parallel work does not collide). **Follow it.**
3. Your phase spec in `docs/agent/phase-*.md` (given in your task).
4. The existing code you will touch (models, services, requests, policies, views, tests). Reuse before creating.

## 2. Set up your worktree (you start in a fresh checkout with no vendor, no .env)
```bash
cp -R /Users/ology/Projects/ai/clinic-billing/vendor ./vendor          # a COPY, never a symlink (PHP resolves symlinks and would autoload the main repo's app/)
cp .env.example .env
sed -i.bak 's/^DB_CONNECTION=.*/DB_CONNECTION=sqlite/; s#^DB_DATABASE=.*#DB_DATABASE='"$(pwd)"'/database/agent.sqlite#' .env && rm .env.bak
touch database/agent.sqlite && php artisan key:generate
php artisan test 2>&1 | tail -5     # record the baseline you started from (expect all green)
```
`database/agent.sqlite` and `.env` are git-ignored or you must not commit them (check `git status` before committing; never commit `.env`, `vendor/`, or `*.sqlite`).
**NEVER touch the real development MySQL database** (`clinic_billing` on 127.0.0.1): do not copy the main repo's `.env`; do not run `php artisan migrate` / `db:seed` / `tinker` against anything except your own SQLite file (your `.env` already points there).
Do not work inside `/Users/ology/Projects/ai/clinic-billing` itself, only in your own worktree. Do not push. Do not `composer require`/install packages unless your spec explicitly allows it (there may be no network).
Tests use in-memory SQLite via phpunit.xml: run with `php artisan test --filter=YourTest`, and the **whole suite** before you finish.

## 3. Architecture rules (existing, mandatory)
- Controllers thin: authorize, validate through a **Form Request**, call a **service**, return view/redirect/JSON. **All business logic in `app/Services`**. All validation in Form Requests (`app/Http/Requests/<Area>/`).
- Statuses/kinds are **PHP backed enums** (`app/Enums`), never magic strings. Permissions via spatie; record-level rules in **Policies**.
- Money: DB `decimal(12,2)`, arithmetic in **integer paise**, never float. Important operations in `DB::transaction` with `lockForUpdate()` where concurrent. Never delete financial records.
- **Multi-tenancy is critical.** Models use `BelongsToOrganization` and/or `BelongsToBranch` (+ `TracksUser`, `Auditable` where it fits). Never bypass global scopes or middleware; never hard-code organization/branch ids; use `org_exists()` / `branch_exists()` validation rules (see `app/Support/helpers.php`). One clinic must never reach another's records; a user must never reach a branch they cannot work in. **Write explicit cross-organization and cross-branch tests.**
- Audit logging: use the `Auditable` trait for audited models (register the type via `config/audit_modules/<module>.php`); sensitive changes must leave a trail.
- Private files (clinical, receipts, payslips): store on a **private disk** (not `public/`), serve only through an authorized controller route, validate mime and size, never expose public URLs.
- Security: CSRF, XSS (escape output), mass-assignment (`$fillable`/`$guarded`), SQL injection (no raw concatenation), rate limits where sensible, no secrets in code, no sensitive data in logs.
- UI: follow the existing design system (`layouts.app`, Bootstrap 5, `public/css/app.css` tokens, DataTables server-side lists as in existing screens, `partials.field`/`partials.select`, SweetAlert confirms via `.js-action`, Toastr). Responsive, accessible labels, empty states, validation messages, confirmation before destructive actions, breadcrumbs. **Every button, form, filter, pagination and export must really work; no placeholder screens, no fake or mock data.** Put module CSS/JS in `public/css/modules/<module>.css` / `public/js/modules/<module>.js` (auto-loaded), prefixing selectors with your module name.
- Database: migrations are additive and safe for existing installs; correct foreign keys, delete behaviour, indexes for common queries; **no destructive schema changes**; use the **migration timestamp prefix given in your spec** so ordering never collides with other phases. Reuse existing tables/columns where appropriate; do not create unnecessary tables.
- Do not change existing business rules or financial calculations without strong justification (document it). Do not remove routes, delete or weaken existing tests. Do not add Node/npm requirements. Do not implement WhatsApp/SMS/email automation. No unrelated features.
- When a decision is genuinely ambiguous, you cannot ask: choose the most conservative option, implement it, and list it under **DECISIONS** in your report.

## 4. Shared files: touch as little as possible
Shared, conflict-prone files: `routes/web.php`, `resources/views/partials/sidebar.blade.php`, `database/seeders/RolesAndPermissionsSeeder.php`, `public/css/app.css`, `public/js/app.js`, `app/Providers/AppServiceProvider.php`, `app/Models/ActivityLog.php`, `README.md`, `PROJECT_DOCUMENTATION.md`, other agents' modules. Use the drop-in files from the contract instead. If you must edit an existing shared file (e.g. a Patient page to add a tab/link, `InvoiceService`), keep it to a few surgical lines and **list every such edit in your report**. Do **not** edit `README.md` or `PROJECT_DOCUMENTATION.md`: write `docs/phase-<n>-<module>.md` (features, tables, models, services, controllers, requests, policies/permissions, routes, views, commands, configuration, manual setup, accounting basis where relevant, known limits).
Name your new classes, tables, routes and permissions with your module prefix (see spec) so nothing collides with other phases.

## 5. Quality bar and testing
- Add unit + feature tests in new files `tests/Feature/<Module>*Test.php`: happy paths, validation, failure cases, **authorization per role (admin / receptionist / doctor), organization isolation, branch isolation**, plus regression for existing features you touch. Tests seed with `RolesAndPermissionsSeeder` (it loads your permissions file) and follow the style of `tests/Feature/AppointmentCalendarTest.php` / `TenancyTest.php`.
- Before finishing: full `php artisan test` must be green (baseline + yours). `./vendor/bin/pint --dirty` (formatting of your changes). `php artisan route:list` and `php artisan view:cache && php artisan view:clear` must work. Check new list screens for N+1 queries (eager load).
- Render your screens at least via feature tests; if you can, also check them in headless Chrome against a **throwaway SQLite** database (never the dev MySQL), as described in `docs/agent/BROWSER_CHECK.md`.
- Never claim something works that you did not run. Report failures honestly. Do not weaken or skip tests to get green.
- SQLite hides MySQL-only differences: avoid MySQL-only SQL; prefer Eloquent/Query builder; note anything that needs a MySQL run in KNOWN ISSUES.

## 6. Finish
Commit everything (except .env/vendor/sqlite) in your worktree on your branch: `git add -A && git commit -m "Phase <n>: <name>"` with trailer `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>`.
Your **final message** must be the completion report in exactly this shape (it is shown to the integrator and the owner):

```
PHASE: <number and name>
IMPLEMENTATION: <features actually completed>
FILES CREATED: <list>
FILES MODIFIED: <list, and call out every SHARED file you edited and why>
DATABASE: <migrations and schema changes>
ROUTES: <new/modified routes>
SECURITY: <tenant, branch, authorization protections>
TESTING: <tests executed/passed/failed; full-suite result; baseline you started from>
UI: <screens and interactions completed>
DECISIONS: <ambiguous points and what you chose>
KNOWN ISSUES: <honest list>
MANUAL STEPS: <migrate, seed, config, anything the owner must do>
BRANCH / COMMIT: <worktree branch name and commit hash>
STATUS: COMPLETE | PARTIALLY COMPLETE | BLOCKED
```
Do not mark COMPLETE if important functionality is missing or tests fail.
