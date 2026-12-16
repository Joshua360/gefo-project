# F06 Phase 3D — Client presentation readiness

## Purpose

Final preparation for the F06 client demonstration. Requires Phases 1, 2A, 2B, 2C, 2D, 3AB and 3C. The current UI is retained. This patch adds a read-only Artisan readiness check, a local/testing-only request guard on demo authentication routes, a safe optional homepage switch, six feature tests and a rehearsal plan. No migrations, packages, credentials, new users or database writes are introduced by installation or by the readiness command.

The seven-module architecture is the intended integrated platform, not evidence that every module has been implemented. The F06 demonstration is a local prototype with live shared authentication, synthetic catalogue fixtures, and non-persistent editorial screens. Keep the DEVELOPMENT PREVIEW notices visible during the client session.

## Install (Windows PowerShell)

Run from `C:\Users\USER\Desktop\gef-platform`. The three intentional replacements are:

- `app/Modules/PublicPortal/Providers/PublicPortalPresentationServiceProvider.php`
- `app/Shared/DemoAuth/routes/web.php`
- `app/Modules/PublicPortal/resources/views/presentation/layout.blade.php`

They are based on the previous 2D/3AB/3C ZIPs. If your local copies have changed, review the full files and merge rather than overwrite. Everything else is new. Do not replace `bootstrap/providers.php`, `.env`, or database files.

```powershell
cd C:\Users\USER\Desktop\gef-platform
$backup = Join-Path $env:TEMP ("gef-before-3d-" + (Get-Date -Format "yyyyMMdd-HHmmss"))
New-Item -ItemType Directory -Path $backup | Out-Null
Copy-Item app\Modules\PublicPortal\Providers\PublicPortalPresentationServiceProvider.php "$backup\PublicPortalPresentationServiceProvider.php"
Copy-Item app\Shared\DemoAuth\routes\web.php "$backup\demo-auth-web.php"
Copy-Item app\Modules\PublicPortal\resources\views\presentation\layout.blade.php "$backup\public-layout.blade.php"
Expand-Archive -Path "$env:USERPROFILE\Downloads\GEF_F06_Phase_3D_Presentation_Readiness.zip" -DestinationPath . -Force
php artisan optimize:clear
php artisan gef:demo-check
```

`gef:demo-check` checks configured local PostgreSQL `gef_platform`, actual connection/database, session/cache tables, existence of at least one allowlisted administrator and one non-admin user, named routes and middleware, fixture consistency, and bundled asset files. It prints PASS/FAIL without dumping credentials, account emails or SQL. It does not authenticate users or render every page. It expects the unchanged synthetic dataset (3 projects, 2 represented cycles, USD 12.7m grants and USD 30m co-financing). If the team has replaced the fixtures, review those assertions instead of changing real data to satisfy them. Only run against the local demo database. If an account check fails, verify the existing accounts and allowlist or use `php artisan gef:demo-user` to create the missing demonstration account. Never use real stakeholder passwords for the demo.

## Enable the homepage at `/`

The provided script compares the COMPLETE current `routes/web.php` against the default Laravel welcome-only route. If it differs, the script aborts without changing it. If it matches, the script lints the proposed file, makes a unique backup in the temp directory, and installs the local/testing root homepage route. The production branch still registers the standard welcome page. `/portal` and all other route names/URLs remain unchanged. In particular, existing homepage navigation links continue to point to `/portal` (both URLs render the same page). If another module owns the root, leave `/portal` as the demo URL and coordinate the merge with that developer.

```powershell
Get-Content routes\web.php
Get-Content tools\gef-preview-root.php
Get-Content tools\gef-enable-preview-home.ps1
& .\tools\gef-enable-preview-home.ps1
php artisan optimize:clear
php artisan gef:demo-check --require-home
```

If PowerShell blocks script execution, leave `/portal` active or, after reviewing the script, run it under a process-only policy with `powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\tools\gef-enable-preview-home.ps1`. Do not change the machine's permanent execution policy. If the script reports a nonstandard route file, send the complete current `routes/web.php` for a safe merge. Do not overwrite custom routes. To undo the switch, restore the exact backup path printed by the script, then clear Laravel caches. The script is optional; if skipped, run `php artisan gef:demo-check` without `--require-home`.

## Automated validation

```powershell
php artisan test --filter=PresentationReadinessTest
php artisan test --filter=PublicPortalPresentationTest
php artisan test --filter=AuthenticatedPresentationTest
php artisan test --filter=PublicProjectCatalogTest
php artisan test --filter=PublicDataContractsTest
```

Expected (prior packages unchanged): 6, 6, 6, 6 and 5 tests respectively. If the optional root switch was not enabled, one of the six readiness tests is skipped. The new tests use array sessions/cache and unsaved users. No migrations are triggered by these new tests.

Run the authentication database test separately ONLY after verifying `phpunit.xml` points at local PostgreSQL `gef_platform_test` and that database is disposable:

```powershell
php artisan test --filter=DemoAuthenticationTest
```

Expected 9 tests. The earlier auth test uses `RefreshDatabase` and includes a local test-database safeguard; never point it at the development database. Expected total: 38 tests (37 passed and 1 skipped if root switch not enabled). These are expected counts, not a statement that they have passed on your machine.

## Launch

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Open `http://127.0.0.1:8000/` (or `/portal` if the root switch was skipped). Hard refresh with Ctrl+F5. Use a normal browser window for the administrator and a private/incognito window for the regular member and guest. Run locally on the presentation laptop and screen-share if needed. Do not expose this preview publicly or change `APP_ENV` to production to try to activate it. Do not rely on noindex as an access control.

## Demonstration and next implementation

See `GEF_CLIENT_DEMO_RUNBOOK.md` for a presentation sequence, rehearsal checklist, truthful status language, limitations and the next implementation gate. The actual project files and local Laravel/PostgreSQL runtime are not available in the build container; the packages were reviewed and linted, but the real feature tests and PowerShell script need to be executed on your machine. No official logos, photographs, counts or contact information were invented or substituted. Existing illustrative artwork/content are preserved.
