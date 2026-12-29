# GEF WordPress local proof of concept

This folder is an isolated experimental stack. It does NOT change Laravel routes, the PostgreSQL database, or the existing CMS. Do not modify Laravel until the WordPress editing experience is accepted.

## Prerequisites
- Docker Desktop with Docker Compose available in PowerShell.
- Your current Git branch should be `feature/f06-wordpress-portal`.

## Start
In PowerShell, from this `wordpress-poc` directory:

```powershell
$port = 8090
$dbPassword = [guid]::NewGuid().ToString('N')
$rootPassword = [guid]::NewGuid().ToString('N')
@"
WP_PORT=$port
WP_DB_PASSWORD=$dbPassword
WP_DB_ROOT_PASSWORD=$rootPassword
"@ | Set-Content -Encoding ascii .env

docker compose config --quiet
docker compose up -d
docker compose ps
```

Open http://localhost:8090 to finish the standard WordPress installation. Choose a strong unique WordPress administrator password. The WordPress dashboard is http://localhost:8090/wp-admin.

Go to Appearance -> Themes and activate `GEF Portal Proof of Concept`. Under Pages -> Add New, create an `About` page. Insert the `GEF About Introduction` pattern (block inserter -> Patterns), replace the sample with your content, add an Image block in the right column, and click Publish. The public test page will be at http://localhost:8090/about/ after setting Settings -> Permalinks to `Post name`.

## Boundaries
- Proof-of-concept URLs are `http://localhost:8090` and `http://localhost:8090/wp-admin`; **not yet** `/portal` or `/cms/admin`. Those require deliberate proxy routing after testing.
- WordPress uses isolated MariaDB 11.4; Laravel continues using PostgreSQL.
- WordPress themes in this directory are tracked in Git; WordPress uploads/database remain in Docker named volumes and do not automatically follow Git branch switches.
- All Docker exposure is on 127.0.0.1 only; MariaDB port is not published.
- Never run `docker compose down -v` unless you intentionally want to delete WordPress uploads and database.
- To stop without losing data: `docker compose down`.
- To restart: `docker compose up -d`.
- `.env` contains local secrets and is ignored by Git; do not commit it.
- Changes to the local WordPress database/media are NOT undone by `git switch`.

## Success criteria
1. Create and edit the About page in Gutenberg.
2. Select a Media Library image or upload during editing.
3. Press Update and see the public page change immediately.
4. Preview on desktop/mobile, adjust blocks, and confirm the GEF design can be closely reproduced.

If these pass, the next stage is matching the current GEF portal templates and carefully planning Laravel/WordPress proxy integration.
