# How a feature module plugs in (read this before building one)

Shared files are conflict magnets, so a module adds itself through these drop-in files instead. Create **your own file** in each folder, named after your module (e.g. `dental`):

| Need | Put it in | Format |
| --- | --- | --- |
| Routes | `routes/modules/<module>.php` | plain PHP, `use` the controllers, wrap in `Route::middleware(['auth','active','verified.if.required','branch','subscription'])->group(...)` (the staff stack used in routes/web.php). Check you do not shadow an existing wildcard route (`php artisan route:list`). |
| Menu items | `config/nav/<module>.php` | `return [['title' => 'Clinical', 'items' => [[label, bootstrap-icon, route-name, active-route-pattern, permission], ...]]];` A title that already exists is merged into that group. |
| Permissions | `database/seeders/permissions/<module>.php` | `return ['permissions' => [...], 'roles' => ['receptionist' => [...], 'doctor' => [...]]];` Admin always gets all. Run `php artisan db:seed --class=RolesAndPermissionsSeeder` (tests do this in setUp). |
| Audit types | `config/audit_modules/<module>.php` | `return ['types' => ['alias' => 'Label'], 'morph' => ['alias' => Model::class]];` plus `use Auditable;` on the model |
| CSS / JS | `public/css/modules/<module>.css`, `public/js/modules/<module>.js` | auto-included on every staff page; prefix every selector with your module name |
| Reports | `config/report_modules/<module>.php` | `return [MyReport::class, ...];` (classes extending `App\Reports\AbstractReport`; they appear on the Reports page with Excel and PDF export) |
| Patient timeline | `config/timeline_modules/<module>.php` | `return [MyTimelineSource::class];` implementing `App\Contracts\PatientTimelineSource`, using `PatientTimeline::makeEvent()` |
| Docs | `docs/phase-<n>-<module>.md` | what you built, tables, routes, permissions, commands, limits. Do NOT edit README.md or PROJECT_DOCUMENTATION.md; the integrator merges docs. |

Everything else (models, services, controllers, requests, views, migrations, tests) goes in new files named for your module. Keep edits to existing shared files minimal and surgical (a few lines), and list every one in your report.
Migrations: use a timestamp prefix unique to your module's phase (see the phase instructions) so ordering never collides.
