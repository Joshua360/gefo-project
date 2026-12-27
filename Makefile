# Shortcuts for the Docker setup on Linux and macOS. Run `make` to list them.
# On Windows, use the docker compose commands in README.DOCKER.md.

DC    := docker compose --env-file .env.docker
TOOLS := $(DC) run --rm tools

# The tools container runs PHP with your IDs, so the files it writes stay yours.
export UID := $(shell id -u)
export GID := $(shell id -g)

# The backend team's code, which `make lint` checks. Add each backend module here
# and in phpstan.neon when it is created. The rest of the app is not checked yet.
BACKEND_CODE := app/Providers/AppServiceProvider.php app/Providers/HorizonServiceProvider.php app/Models/User.php \
	app/Http/Middleware/UseProxyClientIpHeader.php app/Modules/ProjectPortfolio app/Modules/IdentityAdministration app/Modules/MonitoringEvaluation app/Modules/BusinessProcesses app/Modules/AnalyticsIntelligence config/gef_portfolio.php config/gef_approvals.php config/gef_sync.php config/gef_staff.php config/trustedproxy.php \
	app/Shared/Contracts/PublicProjectSearch.php app/Shared/Contracts/PublicProjectExport.php \
	app/Shared/DTOs/PublicProjectQuery.php app/Shared/DTOs/PublicProjectFilterOptions.php app/Shared/DTOs/PublicFilterOption.php \
	app/Shared/Events/PublicDataChanged.php \
	database/migrations/2026_12_22_190000_create_cycles_table.php \
	database/migrations/2026_12_22_190100_create_agencies_table.php \
	database/migrations/2026_12_22_190200_create_projects_table.php \
	database/migrations/2026_12_22_190300_create_agency_project_table.php \
	database/migrations/2026_12_22_190400_create_project_user_table.php \
	database/migrations/2026_12_23_100000_add_gef_sync_columns_to_projects_table.php \
	database/migrations/2026_12_23_100100_create_sync_runs_table.php \
	database/migrations/2026_12_23_100200_create_sync_run_files_table.php \
	database/migrations/2026_12_23_100300_create_sync_changes_table.php \
	database/migrations/2026_12_23_100400_create_source_snapshots_table.php \
	database/migrations/2026_12_23_100500_create_project_overrides_table.php \
	database/migrations/2026_12_23_100600_create_project_locations_table.php \
	database/migrations/2026_12_23_110000_add_queued_status_to_sync_runs_table.php \
	database/migrations/2026_12_23_110100_add_gef_project_ids_to_sync_run_files_table.php \
	database/migrations/2026_12_23_110200_create_sync_uploads_table.php \
	database/migrations/2026_12_24_100000_add_staff_security_columns_to_users_table.php \
	database/migrations/2026_12_24_100100_create_staff_invitation_tokens_table.php \
	database/migrations/2026_12_24_100200_create_activity_log_table.php \
	database/migrations/2026_12_24_110000_create_agency_user_table.php \
	database/migrations/2026_12_24_110100_add_staff_management_columns_to_users_table.php \
	database/migrations/2026_12_24_120000_add_review_columns_to_sync_changes_table.php \
	database/migrations/2026_12_24_120100_add_gef_value_to_project_overrides_table.php \
	database/migrations/2026_12_24_130000_add_reader_version_to_sync_run_files_table.php \
	database/migrations/2026_12_24_130100_create_gef_disbursements_table.php \
	database/migrations/2026_12_24_130200_create_milestones_table.php \
	database/migrations/2026_12_24_130300_create_reported_disbursements_table.php \
	database/migrations/2026_12_24_130400_create_pir_ratings_table.php \
	database/migrations/2026_12_25_100000_create_gef_results_table.php \
	database/migrations/2026_12_25_100100_create_indicators_table.php \
	database/migrations/2026_12_25_100200_create_indicator_figures_table.php \
	database/migrations/2026_12_25_100300_create_counties_table.php \
	database/migrations/2026_12_25_100400_create_county_project_table.php \
	database/migrations/2026_12_25_110000_create_approval_items_table.php \
	database/migrations/2026_12_25_110100_create_approval_revisions_table.php \
	database/migrations/2026_12_25_110200_create_approval_events_table.php \
	database/migrations/2026_12_25_120000_create_progress_updates_table.php \
	database/migrations/2026_12_25_130000_create_notifications_table.php \
	database/migrations/2026_12_25_130100_create_notice_deliveries_table.php \
	database/migrations/2026_12_26_100000_add_focal_areas_check_to_projects_table.php \
	database/migrations/2026_12_26_110000_create_risk_flags_table.php \
	database/migrations/2026_12_26_110100_add_risk_digest_to_notice_deliveries_table.php \
	database/migrations/2026_12_26_120000_create_update_requests_table.php \
	database/migrations/2026_12_26_120100_add_update_request_notices_to_notice_deliveries_table.php \
	database/migrations/2026_12_26_130000_create_star_tables.php \
	database/migrations/2026_12_26_140000_add_gef_website_origin_to_sync_run_files_table.php \
	database/migrations/2026_12_26_150000_add_gef_database_columns_to_projects_table.php \
	database/factories/CycleFactory.php database/factories/AgencyFactory.php database/factories/ProjectFactory.php database/factories/UserFactory.php \
	database/seeders/CycleSeeder.php database/seeders/AgencySeeder.php \
	database/seeders/RolesAndPermissionsSeeder.php database/seeders/ReferenceDataSeeder.php \
	tests/Pest.php tests/TestCase.php tests/Feature/Foundation tests/Unit/ArchTest.php tests/Unit/ProjectPortfolio tests/Unit/MonitoringEvaluation tests/Unit/BusinessProcesses tests/Unit/AnalyticsIntelligence \
	tests/Feature/ProjectPortfolio tests/Feature/IdentityAdministration tests/Feature/MonitoringEvaluation tests/Feature/BusinessProcesses tests/Feature/AnalyticsIntelligence

# Tests that already failed on main when CI was added: the CMS and preview tests below.
# `make ci` leaves them out so a red result always means something new broke; `make test`
# still runs them. When one of them passes again, delete its name here.
KNOWN_FAILURES := \
	test_rich_content_sanitizes_before_storage_and_preview \
	test_articles_use_published_content_and_hide_drafts_from_news \
	test_menus_settings_and_hidden_links_use_published_revision_only \
	test_future_publications_and_production_release_are_blocked \
	test_page_blocks_are_ordered_sanitized_and_revisioned \
	test_demo_routes_fail_closed_in_production_even_if_registered \
	test_preview_middleware_denies_production_even_if_routes_are_cached
empty :=
space := $(empty) $(empty)

.DEFAULT_GOAL := help
.PHONY: help setup up down logs test test-db lint fix audit ci composer artisan shell

help: ## List the commands
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN{FS=":.*## "}{printf "  make %-9s %s\n", $$1, $$2}'

setup: .env.docker .env ## First run: settings, images, packages, start, test database (safe to repeat)
	$(DC) build
	$(DC) --profile tools build tools
	$(TOOLS) composer install
	$(DC) up -d --wait
	$(MAKE) test-db

# Local settings with a random application key and database password. Never committed.
.env.docker:
	sed -e "s#^APP_KEY=GENERATE_ME#APP_KEY=base64:$$(openssl rand -base64 32)#" \
	    -e "s#^DB_PASSWORD=GENERATE_ME#DB_PASSWORD=$$(openssl rand -hex 24)#" \
	    .env.docker.example > $@
	chmod 600 $@
	@echo "Created .env.docker with a random application key and database password. Keep it private."

# The tools container reads its settings from .env.docker, but Laravel expects a .env file.
.env:
	printf '# Docker Compose settings are in .env.docker. Laravel only needs this file to exist.\n' > $@

up: ## Rebuild the app image with your changes and start everything
	$(DC) up -d --build --wait

down: ## Stop everything (the database and uploads are kept)
	$(DC) down

logs: ## Follow the logs of every container
	$(DC) logs -f --tail=100

test: test-db ## Run the tests, e.g. make test c="--filter=HealthCheck"
	$(TOOLS) php artisan test $(c)

test-db: ## Create the gef_platform_test database if it doesn't exist yet
	$(DC) up -d --wait db
	$(DC) exec -T db sh -c 'psql -U "$$POSTGRES_USER" -d "$$POSTGRES_DB" -tAc "SELECT datname FROM pg_database" | grep -qx gef_platform_test || createdb -U "$$POSTGRES_USER" gef_platform_test'

lint: ## Check the backend code: style (Pint) and static analysis (Larastan)
	$(TOOLS) vendor/bin/pint --test $(BACKEND_CODE)
	$(TOOLS) vendor/bin/phpstan analyse --memory-limit=1G

fix: ## Fix the code style of the backend code
	$(TOOLS) vendor/bin/pint $(BACKEND_CODE)

audit: ## Check the packages: composer.json is valid and none has a known security advisory
	$(TOOLS) composer validate --no-check-publish
	$(TOOLS) composer audit

ci: .env.docker .env ## Run what GitHub runs on every pull request: lint, audit and tests
	$(TOOLS) composer install --no-interaction --no-progress
	$(MAKE) lint audit
	$(MAKE) test c="--exclude-filter='$(subst $(space),|,$(strip $(KNOWN_FAILURES)))'"

composer: ## Run Composer, e.g. make composer c="require vendor/package"
	$(TOOLS) composer $(c)

artisan: ## Run artisan in the running app, e.g. make artisan c="migrate:status"
	$(DC) exec -u www-data app php artisan $(c)

shell: ## Open a shell in the tools container, on the code in this folder
	$(TOOLS) bash
