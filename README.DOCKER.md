# GEF Integrated Platform - Docker deployment

Prepared from the uploaded `gef-platform.zip` on 16 December 2026. This is a targeted infrastructure change, not a replacement for the application.

## What this includes

- `Dockerfile`: multi-stage PHP 8.4/Apache, Composer and Node 22/Vite build.
- `compose.yaml`: local-only web application + PostgreSQL 16 with durable named volumes.
- `docker/apache.conf`: serves Laravel exclusively from `public/`.
- `docker/entrypoint.sh`: supports `PORT`, prepares writable folders, links CMS media, optionally migrates and starts Apache.
- `docker/php.ini`: PHP settings appropriate for Laravel and uploaded CMS media.
- `.dockerignore`: excludes local `.env`, credentials, Git history, `vendor`, `node_modules`, databases, caches and uploads from Docker images.
- `.env.docker.example`, `docker/setup.ps1`: reproducible local development configuration with randomly generated keys/passwords.
- A small, **local-development-only** guard adjustment in `CreateDemoUser.php` and `config/gef_demo_auth.php` allowing the PostgreSQL hostname `db` when `APP_ENV=local` and `GEF_LOCAL_DOCKER=true`. Existing database-name and driver restrictions remain.
- `.gitignore`: excludes `.env.docker` from Git.

No existing Laravel routes, Blade/CSS templates, migrations, CMS records or stored data are changed.

## Prerequisites on Windows

Install **Docker Desktop** (WSL2 backend recommended), ensure the Docker engine is running, and keep PHP installed for the guarded patch installer. You do not need local Composer, Node or PostgreSQL to run the Docker stack.

## Apply this package

Extract the provided patch ZIP into `C:\Temp\GEF-Docker`. From the **existing** Laravel repository root (not the extracted patch folder), run:

```powershell
cd C:\Users\USER\Desktop\gef-platform
php "C:\Temp\GEF-Docker\apply.php" (Get-Location).Path --check
```

Continue only when the output includes `CHECK PASS`. If it reports `CONFLICT`, stop and inspect the complete current file; never force overwrite.

```powershell
php "C:\Temp\GEF-Docker\apply.php" (Get-Location).Path
.\docker\setup.ps1

docker compose --env-file .env.docker up --build -d
docker compose --env-file .env.docker ps
```

Then open **http://localhost:8000/portal**. Local demo login is at **http://localhost:8000/login**, and the Filament panel is at **http://localhost:8000/admin**.

The app boots with `RUN_MIGRATIONS=true` in the **local** environment example, which initializes tables on the new Docker PostgreSQL volume. This does not copy existing data from your Windows PostgreSQL database. Your existing local database is left alone.

Create the local demonstration user interactively:

```powershell
docker compose --env-file .env.docker exec app php artisan gef:demo-user
```

For local CMS administrator access, edit **the private** `.env.docker` file to set `GEF_DEMO_CMS_ADMINS` to the email of your newly created user, then restart:

```powershell
docker compose --env-file .env.docker up -d --force-recreate app
```

If any page returns an error, inspect the application logs:

```powershell
docker compose --env-file .env.docker logs -f app
```

Rebuild after application source changes:

```powershell
docker compose --env-file .env.docker up -d --build
```

Stop the stack **without deleting data**:

```powershell
docker compose --env-file .env.docker down
```

Do **not** run `docker compose down -v` unless you intend to delete the Docker PostgreSQL database and stored media.

## Push the infrastructure changes to GitHub

Make sure `.env`, `.env.docker`, `auth.json`, database exports and project ZIPs are not tracked. Check before committing:

```powershell
git status --short
git ls-files -- .env .env.docker auth.json
```

`git ls-files` should show no private files. Stage the Docker infrastructure intentionally:

```powershell
git add Dockerfile .dockerignore compose.yaml .env.docker.example README.DOCKER.md docker/ .gitignore app/Shared/DemoAuth/Console/CreateDemoUser.php config/gef_demo_auth.php
git commit -m "build(docker): containerize GEF Laravel platform for PostgreSQL deployment"
git push origin HEAD
```

## Deploy from GitHub to Railway or Render

The same root `Dockerfile` works for both Docker-compatible hosts. Do **not** upload `compose.yaml` as the production deployment architecture. A cloud host runs the Laravel web container from the `Dockerfile` and provisions PostgreSQL separately.

1. Connect the GitHub repository to a new **Dockerfile-based** web service.
2. Provision a PostgreSQL database and link it using private-network credentials.
3. Configure runtime environment variables **in the hosting provider**, not in GitHub. Example values below must be replaced:

```text
APP_NAME=GEF Integrated Platform
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<your-hostname>
APP_KEY=base64:<new-secret-key>
LOG_CHANNEL=stderr
DB_CONNECTION=pgsql
DB_HOST=<provider-private-postgres-host>
DB_PORT=5432
DB_DATABASE=<provider-db-name>
DB_USERNAME=<provider-db-user>
DB_PASSWORD=<provider-db-password>
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=public
RUN_MIGRATIONS=false
```

To generate a new secret without revealing it, execute locally:

```powershell
php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
```

For **Railway** PostgreSQL, the database exposes `PGHOST`, `PGPORT`, `PGUSER`, `PGPASSWORD`, and `PGDATABASE`; create corresponding reference variables on the application service. The server listens on Railway's assigned `PORT`. In Railway's web service settings, use `/up` as the health check path.

For **Render**, select Docker as the runtime; its default port environment is also handled. Use an external durable PostgreSQL provider as needed. Do not assume a free host retains local media files after redeployment.

**Migrations:** Do not run them automatically on every public deployment. Apply migrations separately during a maintenance/one-off task. For an initial single-instance setup only, `RUN_MIGRATIONS=true` can temporarily be enabled; turn it off afterward. Back up an existing database before schema changes.

**CMS uploads:** The local Compose stack persists `storage/` in the `app_storage` volume. Cloud storage may be ephemeral or require an attached paid volume. Before publishing real media, configure durable storage (for example S3-compatible storage) and review the application media paths.

**Background work:** This compose config uses `QUEUE_CONNECTION=sync` for a simple demo. If the application later uses asynchronous queued jobs, add a separate queue worker service and schedule tasks appropriately.

## Critical limitation: current demonstration routes are local-only

As written in the uploaded application, the `/portal` presentation, `/platform` workspace and `/login` demo authentication are deliberately registered only when Laravel runs in `local` or `testing`. Deploying with `APP_ENV=production` **will not expose those routes**. The default `/` URL displays the Laravel welcome view. This Docker change preserves that restriction deliberately.

**Do not simply switch a public web service to `APP_ENV=local`**, because that would also expose local-only demonstration authentication and fixtures. Before showing the platform to external stakeholders, implement a proper staging access policy and an environment-aware presentation feature flag, and then test them.

## Verification status

The project source and container-related files were inspected. PHP syntax validation, shell syntax validation and targeted package/guard checks were performed while preparing this patch. No Docker daemon is available in the authoring environment, so **the complete Docker build, PostgreSQL initialization and browser smoke test have not yet run**. Your first `docker compose up --build` will provide the actual end-to-end verification.
