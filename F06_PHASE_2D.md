# GEF F06 Phase 2D — Presentation routes and shared frontend architecture

Additive package for the existing Laravel repository. Requires the completed Phase 1, 2A, 2B and 2C code. No new Composer/npm packages, migrations or database tables. Do not extract over files you independently created with the same names.

## Installation (Windows PowerShell)

1. From the existing project root, run `php artisan route:list --path=portal` and check that `/portal` and its child paths are unused. The existing `/f06-preview`, `/login`, `/members`, and `/cms-preview` routes are not replaced.
2. Extract this archive into the Laravel project root, preserving its folders. No existing files are included in the archive.
3. Open `bootstrap/providers.php`. Retain every current provider and add `App\Modules\PublicPortal\Providers\PublicPortalPresentationServiceProvider::class,` immediately before the closing `];`. If already registered, do not add it again. Run `php -l bootstrap/providers.php`.
4. Run `php artisan optimize:clear`, `php artisan route:list --name=gef.portal`, `php artisan view:cache`, and `php artisan view:clear`.
5. Run `php artisan test --filter=PublicPortalPresentationTest` (six tests). These tests do not run migrations; they rely on the local/testing fixture contracts. Retain your separate test database configuration.
6. Run `php artisan serve` if needed, then open http://127.0.0.1:8000/portal.

## Scope

15 GET routes, 14 page templates (the directory is reused for cycle details), shared layout, header/footer/navigation, responsive lightweight CSS, search and filter forms, actual links to the working authentication routes, catalogue-driven project and cycle pages, details assembled from four additional public data services. The news and other editorial sections are sample content. Media, community, contact submission, downloads and database-backed editorial actions are not implemented. All preview responses are local/testing only and marked noindex and no-store. Do not expose an APP_ENV=local/debug instance to the internet.

The existing F06 test landing page and Phase 2C authentication templates still link to `/f06-preview`. They are left unchanged to avoid overwriting your current work; enter `/portal` directly to view the new public site. Later, after the team agrees canonical routes and supplies current shared templates, link them to the new portal and promote the homepage to `/`.

## Next phase

Phase 3A: apply the full approved GEF design system, approved logos, photography and typography; Phase 3B: complete client-facing page designs, including CMS/staff previews in Phase 3C. Confirm brand assets and source records before publication. The current CSS is deliberately self-contained so it can run before frontend compilation. Later integrate with the shared Vite/Tailwind build.

## Verification

All six non-Blade PHP files passed syntax checks. 28 standalone controller checks passed using a stubbed Laravel HTTP/view layer and the Phase 2A/2B fixture contracts. Laravel runtime/Blade compilation, PostgreSQL integration and tests must be executed in the user's project, which is not available in this environment. This is a local preview, not production-ready.
