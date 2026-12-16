# F06 Phase 2B: public data contracts

Additive development scaffold for the existing shared Laravel application. Requires the Phase 2A DTO and FixturePublicProjectCatalog from the preceding implementation. No new package, database table, migration, or change to the existing service provider.

1. In the Laravel project root, run `php artisan make:provider "App\Modules\PublicPortal\Providers\PublicPortalDemoDataServiceProvider"`. This registers the newly generated provider in bootstrap/providers.php. If the provider already exists, inspect it before proceeding; do not generate it again or overwrite any team changes.
2. Extract the ZIP contents directly into the project root. The only expected replacement is the empty provider generated in step 1; all other files should be new. If any files already exist, compare them before replacing.
3. Run `php artisan optimize:clear` and `php artisan test --filter=PublicDataContractsTest`, then `php artisan test --filter=PublicProjectCatalogTest`.

Fixtures bind only in local/testing. The real F01/F02/F03/F05 implementations must be agreed with those owners and registered before production. Fixture documents intentionally have no downloadable URLs. All preview information is synthetic, including totals. representedCycleCount counts only cycles present in the three fixture projects; it is not the official GEF cycle count. There is no AI service or live database integration here. Authentication and editorial writes are separate follow-up work. Never deploy this local demo with APP_DEBUG=true on a public server.
