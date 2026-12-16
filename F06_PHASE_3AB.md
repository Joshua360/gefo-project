# GEF F06 | Phase 3A + 3B

Public website design system and all 15 existing demonstration routes.

## Prerequisite

Install and verify Phases 2A, 2B, 2C and 2D. This update is a patch to that shared Laravel repository, not a new project. The preceding Phase 2D route names, controllers, DTOs, fixture services, service providers and presentation-only middleware are unchanged. No migration, npm, Composer or environment changes are required.

## Install (Windows PowerShell)

Stop the Laravel development server if desired. Open PowerShell at the project root:

```powershell
cd C:\Users\USER\Desktop\gef-platform
$backup = Join-Path $env:TEMP ('gef-f06-before-3ab-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
New-Item -ItemType Directory -Path $backup | Out-Null
Copy-Item app\Modules\PublicPortal\resources\views\presentation "$backup\presentation" -Recurse
Copy-Item app\Shared\DemoAuth\resources\views "$backup\auth-views" -Recurse
Copy-Item public\gef-portal-preview "$backup\public-assets" -Recurse
Write-Host "Backup: $backup"
Expand-Archive -Path "$env:USERPROFILE\Downloads\GEF_F06_Phase_3AB_Public_Website.zip" -DestinationPath . -Force
php artisan optimize:clear
php artisan test --filter=PublicPortalPresentationTest
php artisan serve
```

Adjust the Downloads path if needed. The ZIP deliberately replaces the Phase 2D public Blade templates and CSS, and the Phase 2C shared demo-auth layout and members templates (only their public portal links). If you have independently edited any of those files, compare the current versions with the package before extracting. No auth controllers, `.env`, bootstrap providers, routes, database records, or tests are overwritten.

Open `http://127.0.0.1:8000/portal` and use Ctrl+F5 to refresh the stylesheet. The Laravel root page and `/f06-preview` remain as before. The public presentation uses `/portal`; do not alter the shared root route yet.

## Public routes

- `/portal` — homepage, dynamic sample statistics, focal areas, sample project cards and news.
- `/portal/about` — purpose and official content placeholders.
- `/portal/cycles` and `/portal/cycles/GEF-8` — cycle listing and filtered project directory.
- `/portal/projects` and `/portal/projects/DEMO-001` — project catalogue, search and filters, project sections, financials, progress, documents and insights.
- `/portal/news` and `/portal/news/portfolio-briefing-preview` — editorial listing and article detail.
- `/portal/gallery` — responsive illustration gallery with modal viewer.
- `/portal/documents` — filterable sample document metadata.
- `/portal/community` — illustrative forum and poll, voting disabled.
- `/portal/contact` — enquiry UI, intentionally disabled; no personal data submitted.
- `/portal/search`, `/portal/sitemap`, `/portal/help` — search results, sitemap and FAQ accordion.
- `/login`, `/members`, `/members/profile`, `/cms-preview` — existing authentication and protected workspace; unchanged security. The first two demo-auth templates link back to `/portal` when available.

## Design and presentation safeguards

GEF-inspired green, blue, gold and focal-area accents, light background, Georgia display headings and Segoe UI/Arial body typography. Native CSS and small progressive-enhancement JS are bundled locally. No external image, font or CDN dependencies. All seven SVG landscapes are original conceptual illustrations, not documentary imagery or official brand assets. The circular symbol is a temporary interface identifier, not the authorised GEF logo. Replace it and the illustrations with stakeholder-approved logos and licensed photographs before publication. Official brand typography is not implemented in this preview. Sample portfolio values are sourced from the fixture contracts, not official GEF totals. The development-only middleware and noindex controls remain in place; the preview is for a private local demonstration, not an exposed public deployment.

Live CSV export, document downloads, community actions, contact submission, content editing and publishing remain pending. The next priority is Phase 3C: redesign the working login, member workspace and CMS interface previews, then Phase 3D: integrated presentation checks.

## Verification

A small PHP template-rendering harness (not Laravel Blade) rendered all 15 route layouts plus two empty-data states. All 20 public templates were compiled to PHP and linted in that harness. Chromium checked all 17 rendered cases at 1440px and 390px (34 checks): no horizontal overflow or broken image assets, one page heading, preview notice, no JS errors, gallery modal and mobile menu interactions. JavaScript syntax check passed. Screenshots were generated from the harness, not the live Laravel app. Actual Blade compilation, Laravel route/integration tests and PostgreSQL-backed authentication must still be verified in your local environment.

Existing tests to run:

```powershell
php artisan test --filter=PublicPortalPresentationTest
php artisan test --filter=PublicDataContractsTest
php artisan test --filter=PublicProjectCatalogTest
```

Only run `DemoAuthenticationTest` once the disposable local PostgreSQL `gef_platform_test` database configuration has been verified. It uses RefreshDatabase.
