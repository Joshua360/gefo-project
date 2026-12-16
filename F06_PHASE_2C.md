# GEF F06 | Phase 2C: Shared demonstration authentication

This additive scaffold uses Laravel's default `web` guard and `App\Models\User` with the existing PostgreSQL `users` table. It is shared code, not a separate F06 identity system. No new migration or package is included. The F07 team must agree how to replace this scaffold with final shared authentication and role management before deployment.

## Before installation

- Work in the existing `gef-platform` Git working copy and commit/back up your Phase 2B work.
- Run `php artisan route:list` and check that `/login`, `/logout`, `/members`, `/members/profile` and `/cms-preview`, and their proposed names, are not already in use. If F07 or a starter kit already owns authentication, do not register this provider; use the existing authentication instead.
- Ensure PostgreSQL `gef_platform` has been migrated and `App\Models\User` is the default authentication model. The actual local source was not available to inspect.
- Ensure `APP_ENV=local` and `SESSION_SECURE_COOKIE=false` for local HTTP. Use `SESSION_DRIVER=database` and `CACHE_STORE=database` with migrated default Laravel tables.

## Install (Windows CMD)

1. `cd /d C:\Users\USER\Desktop\gef-platform`
2. `php artisan make:provider "App\Shared\DemoAuth\Providers\DemoAuthServiceProvider"`
3. Extract this ZIP directly into the project root. Only replace the just-generated empty provider; if any other file already exists, compare it first. The generator registers the provider in `bootstrap/providers.php`. No existing project files are supplied for replacement.
4. Add `GEF_DEMO_CMS_ADMINS=admin@example.test` to `.env`, using the email you will actually assign to the CMS demo account. Comma-separate multiple addresses. This is a temporary access allowlist, not a production roles table. Do not commit `.env`.
5. `php artisan optimize:clear`
6. `php artisan migrate` (never use migrate:fresh on the development DB)
7. `php artisan gef:demo-user` (name/email/password prompted; use the exact lowercased email at login). Repeat for a regular member not included in the allowlist. The command refuses other databases and does not overwrite accounts. Use unique strong passwords; do not share them in chat.
8. `php artisan serve` if not already running, then visit http://127.0.0.1:8000/login. Test both accounts.

## Routes

GET /login; POST /login; POST /logout; GET /members; GET /members/profile; GET /cms-preview (allowlisted user only). The public `/f06-preview` route remains unchanged. The views use a dedicated CSS file and no asset compilation. CMS content management is a preview only. No password reset, registration, MFA, account editing, or project-level roles are provided yet.

## Tests

The `DemoAuthenticationTest` uses RefreshDatabase and WILL recreate tables in the disposable test database. Before doing so it verifies testing environment, loopback PostgreSQL and the actual database name `gef_platform_test`. It will refuse to refresh the development database. Keep your existing `phpunit.xml` test DB entries, ensure the PostgreSQL credentials are available and remove any overriding `DB_URL` from test config. Use `CACHE_STORE=array` and `SESSION_DRIVER=array` in PHPUnit to isolate tests. Do not point tests at shared or production DBs.

Run `php artisan config:clear` and `php artisan test --filter=DemoAuthenticationTest` (9 tests expected). Then rerun `php artisan test --filter=PublicDataContractsTest` and `php artisan test --filter=PublicProjectCatalogTest`.

## Environment and security notes

The provider registers routes and the gate only in local/testing. The controllers independently check the environment. Never deploy the demo authentication scaffold or local route/config caches to production. The allowlist uses email identity and is only for the demo; later use F07 permissions. CSRF is supplied by Laravel web middleware; credentials are validated, session ID regenerated on login, logout invalidates session and rotates CSRF token, and login attempts are throttled. Protected views send no-store cache headers. These routes do not supersede an existing login implementation.

Production and any externally reachable client demo must use a centrally agreed access policy, HTTPS, appropriately configured cookies, and the shared F07 authentication solution. The CSS mark is a temporary graphic, not the official GEF logo; approved assets and final design system are Phase 3.

## Verification status

All seven non-Blade PHP source files passed PHP syntax checks. Blade compilation and end-to-end HTTP/database tests have not been run. The real Laravel project, Composer dependencies and PostgreSQL server are not available here; run the integration tests in your local environment. No existing migrations, users, or configuration have been modified by this package.
