# Transformation wave briefs: read after COMMON.md

You are executing part of `docs/transformation/PLAN.md` (revision 4, owner-approved). **Read it fully first**, then `COMMON.md` (worktree setup, architecture rules, report format) and `docs/MODULE_CONTRACT.md`.
Overrides to COMMON.md for this programme:
- Your migration prefixes are given in your brief (PLAN section 9). Destructive migrations are allowed **only** where PLAN 9b lists them, with the stated limits.
- You own **only** the files PLAN section 7 assigns to you. For any other shared file, do not edit: list the exact change you need under `REQUESTS TO INTEGRATOR` in your report. Never edit `routes/web.php`, `bootstrap/app.php`, `bootstrap/providers.php`, `app/Providers/*` (the integrator applies those at merge; say precisely what lines).
- Existing tests may be edited **only** for setup that the programme legitimately changes; never weaken an assertion; list every edited/deleted test with the reason. Keep the baseline (1,028 tests) green; add tests for everything new.
- Never touch the real MySQL database; disposable SQLite only. Never deploy. No demo data. No secrets in source control.
- Do not add Node/npm needs. UI work must follow the existing design system and keep Light/Dark working.
- Commit in logical steps in your worktree (the brief says how many commits). Final message = the report format in COMMON.md section 6 plus a `REQUESTS TO INTEGRATOR` section and a `DECISIONS` section.
