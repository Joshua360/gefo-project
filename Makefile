# Shortcuts for the Docker setup on Linux and macOS. Run `make` to list them.
# On Windows, use the docker compose commands in README.DOCKER.md.

DC    := docker compose --env-file .env.docker
TOOLS := $(DC) run --rm tools

# The tools container runs PHP with your IDs, so the files it writes stay yours.
export UID := $(shell id -u)
export GID := $(shell id -g)

# The backend team's code, which `make lint` checks. Add each backend module here
# and in phpstan.neon when it is created. The rest of the app is not checked yet.
BACKEND_CODE := app/Providers/AppServiceProvider.php app/Providers/HorizonServiceProvider.php \
	tests/Pest.php tests/TestCase.php tests/Feature/Foundation tests/Unit/ArchTest.php

.DEFAULT_GOAL := help
.PHONY: help setup up down logs test test-db lint fix composer artisan shell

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

composer: ## Run Composer, e.g. make composer c="require vendor/package"
	$(TOOLS) composer $(c)

artisan: ## Run artisan in the running app, e.g. make artisan c="migrate:status"
	$(DC) exec -u www-data app php artisan $(c)

shell: ## Open a shell in the tools container, on the code in this folder
	$(TOOLS) bash
