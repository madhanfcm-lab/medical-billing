# B-2: specialty-configurable website, presets, onboarding, seeders

## What it does
- **Presets** (`config/specialty_presets/<specialty>.php`, all 10 specialties): departments, a service catalogue with **editable starting fees** (rupees, GST 0, edit under Masters > Services), inventory categories, extra expense categories, and a `website` block (schema.org type, wording terms, tagline, intro, about, treatments with FAQs, "also available" list, optional why/steps/faqs). Presets are configuration only: no patients, invoices, doctors or other business records.
- **`App\Services\SpecialtyPresetApplier`** implements `App\Contracts\AppliesSpecialtyPresets`. Idempotent (a per-clinic settings marker `specialty_presets_applied` plus matching by name including soft-deleted rows), organization-scoped (plain queries with the organization id, works from the console), never deletes/updates/revives a row. Expense categories: `ExpenseCategoryService::seedDefaults()` plus the specialty extras matched by slug. `applyAndReport()` returns the counts.
- **Website**: `WebsiteContent` resolves the clinic's specialty (primary specialty; neutral General Medicine wording when none; a clinic still in `pending_review` with Dental enabled keeps the dental starter site), and exposes `term()`, `copy()`, `schemaType()`, `starterTreatments()`, `inLocation()`. What the clinic entered (settings `site_*`, its own treatment pages, branches, doctors) always wins. `config/website.php` now holds neutral wording only (no dental text, no town, no "Harya").
- **Seeders**: `DatabaseSeeder` = roles/permissions + `AdminUserSeeder`. A clinic admin is created only when `ADMIN_EMAIL` is set (password `ADMIN_PASSWORD`, else generated and printed once, in every environment). `DemoDataSeeder` / `HaryaTeamSeeder` stay for explicit use (`--class=`); the demo seeder creates `admin@clinic.test` (demo password) when `ADMIN_EMAIL` is unset.
- **Setup guide**: `resources/views/dashboard/_setup-guide.blade.php` (self-guarding) backed by `App\Services\SetupGuideService`. Visible only to clinic admins (not platform owners) of a configured clinic with incomplete setup. Items: branch details (address and phone), doctors, employees, services and fees (a non-zero fee other than the system's "Doctor consultation" row), inventory categories, billing settings (clinic address and phone). Ticks come from real data, each item links to the real screen. C-1 includes it with `@include('dashboard._setup-guide')`.
- Fixed on the way: JSON-LD `'@context'` inside Blade was compiled as the `@context` directive and produced broken JSON-LD on every public page; now `'@@context'`.
- Website admin wording: "Smiles" became "Results"; more icons for the new starter treatments; the "load starter treatments" button copies the clinic's specialty starters.

## Tables / routes / permissions
None added (no migrations, no routes, no permissions).

## Manual steps
Integrator binds `AppliesSpecialtyPresets` to `SpecialtyPresetApplier` (see report). Existing installs: nothing to run. Fresh installs: set `ADMIN_EMAIL` (and optionally `ADMIN_PASSWORD`) in `.env` before `db:seed` if a first admin is wanted.

## Known limits
Fee defaults are placeholders, not market prices. Fixed layout strings (title fallback, WhatsApp text, "Emergency toothache" link, `geo.region`, og image fallback) live in `website/layout.blade.php` (A-1's); see the integrator request.
