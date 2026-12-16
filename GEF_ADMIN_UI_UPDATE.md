# GEF F06 — Administration UI upgrade

Apply this overlay to the existing `gef-platform` repository on the F06 branch. It is based on the supplied December 16 archive, not a new application. Review any local changes made since that archive before overwriting the matching paths.

## Installation

1. Back up or commit your current work. Extract the ZIP into the root of the existing Laravel repository (the directory containing `artisan`, `app`, `public`, and `resources`). Merge folders and replace matching files; do not replace whole directories.
2. From that repository root run:

```bash
php artisan optimize:clear
```

If your deployment uses an authoritative Composer class map, also run `composer dump-autoload` to discover the new widget. Restart any long-running PHP workers if used, then hard-refresh `/admin`.

No database migration, dependency installation, Node/Vite rebuild or environment change is required. The stylesheet is loaded as an ordinary static public asset, after Filament's built-in stylesheet.

## Changes

- A unified forest-green sidebar, white topbar, responsive workspace, table styling, form controls and keyboard focus treatment.
- Dashboard with actual CMS counts (pages, news, private media images, banners), published page/article counts, permission-aware quick actions and recent audit events.
- Three navigation groups, resource icons, list page explanations and publication badge colours.
- Matching style for the private page, article, banner, menu and settings revision history screens.
- A guarded PostgreSQL dashboard presentation feature test.

## Unchanged

Existing routes, authentication and authorization, draft/revision services, database schema, publication logic, private file delivery, temporary upload behavior, upload limits, and public/member portals remain unchanged. The media upload error is deliberately not fixed in this patch. No real project portfolio analytics or F04/F07 integrations are introduced.

## Verification

PHP syntax checks and class loading against bundled Filament source passed in the review environment. Full Laravel HTTP tests and browser rendering were not executed: the environment lacks PostgreSQL/PHP database and other required extensions. Run the following checks on your local installation.

- Open `/admin` as the authorized local CMS administrator; verify the counts and navigation.
- Open all eight CMS resources; exercise search, filters, table actions, and forms. Confirm the sidebar works collapsed and on mobile.
- Open a private revision history view and confirm release controls remain unchanged.
- On the disposable local PostgreSQL `gef_platform_test` database only, run `php artisan test --filter=AdminDashboardPresentationTest`. Never reset or migrate the production database for tests.
- Verify that guests and regular members still cannot access `/admin`.

If you need to roll back, restore the original tracked files from your backup/commit and remove the new widget, stylesheet, admin views, test and this note. Clear caches again.
