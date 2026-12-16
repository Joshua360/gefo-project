# F06 Phase 3C — authenticated presentation workspace

Requires the existing Phase 1, 2A, 2B, 2C, 2D and 3AB files. This is a patch, not a separate Laravel application. No database migrations, extra packages or service-provider registration are needed. Existing PostgreSQL accounts, passwords, auth controller and public routes are untouched. It relies on `public-portal` (Phase 1) and `gef-demo-auth` (Phase 2C) view namespaces, the public catalogue and the Phase 3AB bundled illustrations.

## Install (Windows PowerShell)

From the project root, review/backup the files that will be overwritten. If you have made custom changes, compare and merge rather than replacing those files. A reference copy of the original route file is in the Phase 2C ZIP. The expected replacements are `app/Shared/DemoAuth/routes/web.php`, `resources/views/{layout,login,members,cms}.blade.php` within that DemoAuth directory, and `public/gef-demo-auth/auth.css`. All other files in this package are new.

```powershell
cd C:\Users\USER\Desktop\gef-platform
$backup = Join-Path $env:TEMP ("gef-before-3c-" + (Get-Date -Format "yyyyMMdd-HHmmss"))
New-Item -ItemType Directory -Path $backup | Out-Null
Copy-Item app\Shared\DemoAuth "$backup\DemoAuth" -Recurse
Copy-Item public\gef-demo-auth "$backup\assets" -Recurse
Expand-Archive -Path "$env:USERPROFILE\Downloads\GEF_F06_Phase_3C_Authenticated_Workspace.zip" -DestinationPath . -Force
php artisan optimize:clear
php artisan route:list --name=gef.cms
php artisan test --filter=AuthenticatedPresentationTest
```

Expected: six feature tests pass (guests redirected, member workspace, member CMS denial, all admin screens, editor slug checks, no mutating CMS routes). These tests use unsaved users and array sessions/cache; no database migrations. The original `DemoAuthenticationTest` remains unchanged and can be run separately with the previously configured disposable PostgreSQL `gef_platform_test` database.

Run `php artisan serve` if not already running, then visit `/login`. Sign in with the existing administrator account. The `GEF_DEMO_CMS_ADMINS` environment value must still include the email of that account. Clear cached config with `php artisan optimize:clear` if you adjust the allowlist. Refresh browser assets with Ctrl+F5.

## Routes

Existing: `/login`, `/members`, `/members/profile`, `/cms-preview` and `/portal`. Added: `/members/projects`, `/members/notifications`, `/cms-preview/pages`, `/cms-preview/pages/home/edit` (and about, contact, help slugs), `/cms-preview/news`, `/cms-preview/banners`, `/cms-preview/media`, `/cms-preview/menus`, `/cms-preview/publishing`, `/cms-preview/analytics`, `/cms-preview/settings`. All new pages are GET-only. The eight CMS section URLs share a whitelisted route. The CMS routes inherit `auth:web` and `can:gef-demo-cms`, and new CMS controllers enforce the same gate. Unknown sections and slugs return 404. The existing local/testing environment restriction remains.

## Scope

- Live Laravel login/logout, profile, access checks and existing session handling.
- Members portfolio uses existing public project catalogue contract; it does NOT imply user-specific assignments or private data access.
- Example notifications and editorial records are visibly labelled. Page editor updates a temporary DOM preview (plain text only); reset and filters work, media viewer works. No save, publish, upload, menu edit, analytics tracking or workflow mutation occurs. Buttons for future operations are disabled. No separate identity/CMS data store is introduced. The final Filament resources and F07 role policies will be implemented after the presentation.
- Uses same brand palette, Georgia/Segoe UI and bundled conceptual illustrations from Phase 3AB. Approved brand assets and official content still pending.

## Validation

PHP lint passed on the five non-Blade PHP files; JavaScript syntax check passed. A lightweight PHP rendering harness compiled and linted the Blade templates and rendered 17 views/states. Chromium checked all 17 at desktop and mobile widths (34 checks) for page layout/overflow, filter empty states, safe text-only draft changes/reset, media dialog, mobile navigation, password toggle and member navigation visibility. This is not a real Laravel/PG integration run; the six included Laravel feature tests and the previous auth tests should be run locally. Screenshots are simulated data previews, not a live client deployment.
