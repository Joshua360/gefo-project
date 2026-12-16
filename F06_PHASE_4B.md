# GEF F06 Phase 4B - PostgreSQL content and revision foundation

## Scope

Additive source package for the existing Laravel application. No existing application files are replaced, and no new providers or dependencies are required. This phase adds six CMS tables, six Eloquent models, one authorized draft service and ten integration tests. It does not register a new Filament resource, publish content, seed the database or alter the public website. `/admin`, `/cms-preview`, `/portal` and existing authentication are unchanged.

## Installation (Windows PowerShell)

1. Back up `gef_platform` using pgAdmin (or `pg_dump`) and commit the current project if using Git. Inspect the archive before extraction. The migration assumes Laravel's existing `users.id` bigint key and a normal PostgreSQL search path with no table prefix. If other developers have introduced CMS tables, reconcile the schema before proceeding.
2. Verify the installed database connection:

```powershell
cd C:\Users\USER\Desktop\gef-platform
php artisan tinker --execute="dump(config('database.default'), DB::selectOne('SELECT current_database() AS name')->name);"
```

Expected: `pgsql`, `gef_platform`. The migration rejects other database engines.

3. Extract the archive into the project root (do not overwrite any independently created files):

```powershell
Expand-Archive -Path "$env:USERPROFILE\Downloads\GEF_F06_Phase_4B_CMS_Foundation.zip" -DestinationPath .
php artisan optimize:clear
php artisan migrate --path="database/migrations/2026_12_15_120000_create_f06_cms_content_tables.php" --pretend
php artisan migrate --path="database/migrations/2026_12_15_120000_create_f06_cms_content_tables.php"
php artisan migrate:status
```

Review the pretend output before executing the actual migration. No seed records are inserted. PostgreSQL's transactional schema migrations normally roll back the schema if a migration fails. Do not run `migrate:fresh` against the development database.

4. Run the dedicated test suite:

```powershell
php artisan test --filter=CmsContentFoundationTest
```

Expected: 10 passing tests. `RefreshDatabase` may recreate the entire test database. The test class verifies the testing environment, PostgreSQL driver, local host and actual database name `gef_platform_test` before running migrations. Keep the test database disposable, and ensure `phpunit.xml` or `.env.testing` selects it rather than the development database.

5. Run `php artisan gef:demo-check` and visit `/admin` and `/portal` to confirm the earlier interfaces are unaffected.

## Tables

| Table | Purpose |
|---|---|
| cms_pages | Permanent page slug, creator, publication pointer and timestamp |
| cms_page_revisions | Append-only title, summary and plain-text body history |
| cms_articles | Permanent news article slug, creator, publication pointer and timestamp |
| cms_article_revisions | Append-only article content and category reference |
| cms_categories | Article categories |
| cms_activity_logs | Append-only page/article draft actions and actor IDs, with JSONB details |

A composite foreign key guarantees a publication pointer refers to a revision of the same page/article. A check constraint requires publication timestamp and pointer to be either both present or both absent. Revision numbers are unique per item and must be positive. PostgreSQL triggers reject updates and deletes to revision and audit rows, including accidental direct SQL changes. This is not tamper-proof against database owners, nor a substitute for backup, access control or shared F07 audit infrastructure. User deletion is restricted while referenced; retention and anonymisation must be coordinated with F07. No publication or deletion endpoint is included. Category creation is authorized, but category-level audit and full category management are deferred to Phase 4D.

## Model/service conventions

`App\Modules\PublicPortal\Models\Cms` contains `CmsPage`, `CmsPageRevision`, `CmsArticle`, `CmsArticleRevision`, `CmsCategory` and `CmsActivityLog`. All use guarded attributes. The `DraftContentService` in `App\Modules\PublicPortal\Services\Cms` validates permitted fields, checks the existing `gef-demo-cms` gate against a persisted account and writes a content revision and audit record in one transaction. Editing uses a parent-row lock and requires the expected revision number, so two editors cannot silently overwrite each other's drafts. It does not write publication pointers.

For Phase 4C, the page resource must use `createPage(User $actor, string $slug, array $content)` and `revisePage(User $actor, CmsPage $page, int $expectedRevision, array $content)` instead of direct model mutation. The article equivalents will be used in Phase 4D. Use `latestRevision` for authorized editing and `published()->with('publishedRevision')` for future public read queries. Render bodies as escaped plain text, never raw HTML. HTML/rich text sanitization, approval, publication and public frontend integration are future work. The existing public portal does not query these tables yet. Slugs are fixed through this service; slug changes and routing conflicts require later controlled handling. Category naming is not versioned, but category assignment is captured per article revision.

The demo permission gate is local/testing only. Production deployment will require integration with the real F07 permission policies. Final table names, user-key contract, and shared audit approach remain subject to team agreement. Banner/menu/settings tables are deferred until Phase 4E/4F. F03 remains the owner of media assets.

## Rollback

If this migration is the most recent applicable migration and no CMS data is needed, its down method removes the six tables and trigger function. This destroys CMS data, so back up first. Do not roll back unrelated migrations. Do not remove the source package before running the appropriate migration rollback. For a shared or populated environment use a reviewed forward migration instead.

## Validation

All nine PHP files were checked with PHP 8.4 syntax lint. The Laravel framework and a live PostgreSQL connection are not present in the build environment; the integration tests and migration have not been executed here. Test on the disposable local database before moving to the next phase.
