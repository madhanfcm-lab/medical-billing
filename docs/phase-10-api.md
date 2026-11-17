# Phase 10 (Part B): REST API foundation

A versioned JSON API (`/api/v1`) for future mobile apps. It reuses the web app's services, policies, permissions and tenant/branch scopes, so a rule that applies on screen applies identically to an API call. Prefix `api`. Endpoint reference with examples: `docs/api-v1.md`.

## Token guard: own implementation, not Sanctum

`laravel/sanctum` is not in `composer.json` or `vendor/` and there was no network to install it, so a minimal personal-access-token guard was built. It deliberately mirrors Sanctum (token format `{id}|{secret}`, `Authorization: Bearer ...`, abilities, expiry, revoke, last used), so replacing it later is a drop-in: install Sanctum, swap `AuthenticateApiToken` for `auth:sanctum` and `ApiTokenService::issue()` for `createToken()`. (Sanctum's migration creates `personal_access_tokens`; this module's table is `api_tokens`, so the two never collide.)

- Only `sha256(secret)` is stored; the plain token is shown once, at login. Lookup is by id, then `hash_equals`.
- Abilities (`patients:read`, `appointments:read`, `appointments:write`, `visits:read`, `invoices:read`, `payments:read`, `treatments:read`, `dashboard:read`, or `*`) can narrow a token. A call needs **both** the token ability and the person's own spatie permission.
- Expiry (`API_TOKEN_TTL_DAYS`, default 30), revocation (`POST /auth/logout`, `/auth/logout-all`), `last_used_at` (updated at most once a minute), at most `API_MAX_TOKENS_PER_USER` (10) live tokens per person (the oldest are revoked).
- Checked on **every** request, not just at login: the person is active, not the platform owner, the clinic is not suspended, e-mail verified when `REQUIRE_EMAIL_VERIFICATION` is on, and holds `api.access`. Deactivating a login, suspending a clinic or removing the permission therefore takes effect immediately.
- No session, no cookie, no CSRF. A web session never opens the API.
- Issuing and revoking a token is audited (`api_token` type in the audit log, never the secret).

## Request pipeline

`api.json` (JSON only, `Cache-Control: no-store`) → `throttle:api` → `ResolveTenantHost` (clinic's own address) → `api.auth` → `api.subscription` → `api.branch` → `permission:<perm>` → `api.ability:<ability>` → Form Request → policy → service → Resource.

- **`ResolveApiBranch`** is the API twin of `ResolveBranch`: same checks (clinic address, user has a clinic, has an active branch) and the same `CurrentBranch` call, so every `BelongsToBranch` / `BelongsToOrganization` scope filters exactly as on the web. The branch comes from header `X-Branch: <id|all>` or `?branch=`; no header = the person's home (oldest) branch. A branch the person cannot work in is `403`; garbage is `422`. `all` needs two or more branches. It clears `CurrentBranch` in `terminate()`.
- **`EnforceApiSubscription`**: when the clinic is `readonly` (lapsed beyond the grace days), anything but GET/HEAD/OPTIONS returns `402`. Logout still works.
- Ids are plain route parameters (`whereNumber`), not model-bound, so the branch is known before any lookup. Another clinic's or branch's record simply does not exist: `404`. Within the clinic, policies decide (`403`), e.g. a doctor opening a patient they have not treated.

## Rate limits (`config/api.php`, `.env`)

| Limit | Default | Key |
| --- | --- | --- |
| Every call | 120/min | hash of the bearer token (the IP when there is none) |
| Every call | 300/min | IP (also stops token guessing) |
| Login | 5/min | e-mail + IP |
| Login | 20/min | IP |

Exceeding returns `429` with `Retry-After`.

## Endpoints (all under `/api/v1`)

| Method and path | Permission | Ability | Notes |
| --- | --- | --- | --- |
| `POST /auth/login` | none (the only public one) | | 201 with token |
| `GET /auth/me` | `api.access` | | person, clinic, branches, current branch, subscription state |
| `POST /auth/logout`, `/auth/logout-all` | `api.access` | | revoke this / every token |
| `GET /patients`, `/patients/{id}` | `patients.view` | `patients:read` | doctors: only patients they treated (`Patient::visibleTo`, `PatientPolicy::view`) |
| `GET /doctors` | `appointments.view` | `appointments:read` | id, name, specialization |
| `GET /appointments`, `/appointments/{id}` | `appointments.view` | `appointments:read` | doctors: own only (`AppointmentPolicy::view`) |
| `POST /appointments` | `appointments.manage` | `appointments:write` | `AppointmentService::book`; same `StoreAppointmentRequest` rules as the web (subclassed) |
| `GET /visits`, `/visits/{id}` | `visits.view` | `visits:read` | doctors: own (`VisitPolicy`) |
| `GET /invoices`, `/invoices/{id}` | `invoices.view` | `invoices:read` | detail has lines and payments; doctors: own patients (`InvoicePolicy::view`) |
| `GET /payments`, `/payments/{id}` | `payments.collect` or `invoices.view` | `payments:read` | those without `payments.collect` see own patients' only (`PaymentPolicy::view`) |
| `GET /treatment-plans`, `/treatment-plans/{id}` | `dental.view` | `treatments:read` | dental plans with procedures; `DentalPlanPolicy::view` |
| `GET /dashboard/summary` | `reports.view` (admin only) | `dashboard:read` | Phase 3 numbers from `FinancialAnalyticsService` (no charts) |

Invoices and payments are read-only over the API; money is created/cancelled on the web.

## Response shape

Success: `{"data": ..., "meta": {...}, "links": {...}, "message": "..."}` (`meta` and `links` on paginated lists, `message` on writes). Errors: `{"message": "...", "errors": {"field": ["..."]}}` (`errors` only for 422). Statuses: 200, 201, 401, 402 (read-only clinic), 403, 404, 405, 422, 429, 500. Messages never contain class names, SQL or stack traces (`ApiExceptionRenderer`; with `APP_DEBUG=true` an unexpected 500 still shows Laravel's debug page).

Resources list their fields explicitly (`app/Http/Resources/Api`), so `organization_id`, `branch_id`, `created_by`, `updated_by`, password hashes, tokens and `batch_ref` are never present. Money is a string with two decimals (`"1250.00"`). Dental X-rays, clinical notes and consent files are not exposed.

## Files

- Config / migration / permission: `config/api.php`, `database/migrations/2026_12_10_100001_create_api_tokens_table.php` (table `api_tokens`), `database/seeders/permissions/api.php` (`api.access`), `config/audit_modules/api.php`.
- Code: `app/Models/ApiToken.php`, `app/Services/ApiTokenService.php`, `app/Http/Middleware/Api/*`, `app/Providers/ApiServiceProvider.php` (middleware aliases, rate limiters), `app/Support/ApiExceptionRenderer.php`, `app/Http/Controllers/Api/V1/*`, `app/Http/Requests/Api/*`, `app/Http/Resources/Api/*`, `routes/api.php`.
- Tests: `tests/Feature/Api/{ApiTestCase,ApiAuthTest,ApiResourcesTest,ApiTenancyTest}.php`.
- Shared files touched: `bootstrap/app.php` (api routing line, JSON exception rendering for `/api/*`), `bootstrap/providers.php` (register `ApiServiceProvider`).

## Manual steps

`php artisan migrate`; `php artisan db:seed --class=RolesAndPermissionsSeeder` (adds `api.access` to admin, receptionist, doctor; custom roles need it granted by hand). Optionally set `API_TOKEN_TTL_DAYS`, `API_RATE_LIMIT`, `API_LOGIN_ATTEMPTS` in `.env`. Serve over HTTPS only (bearer tokens). Behind a proxy, configure trusted proxies so rate limits see real client IPs. Expired/revoked token rows are pruned when the same person next signs in.

## Known limits

- Read-mostly: only appointment booking writes. No appointment confirm/cancel/reschedule, patient create/update, visit create, payment or invoice endpoints yet.
- No refresh tokens; a client signs in again when the token expires.
- Rate limit counters use the app cache; with several servers use a shared cache (Redis/database).
- Verified on SQLite only; nothing MySQL-specific was added.
