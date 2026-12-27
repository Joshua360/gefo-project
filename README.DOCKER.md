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

## Backend services and developer tools

Added by the backend team. The app container, the Dockerfile's final image and the Railway deployment work as before.

| Container | What it does | Where |
|---|---|---|
| `app` | The website, as before | http://localhost:8000 |
| `worker` | Laravel Horizon: runs queued jobs (GEF data sync, document processing, emails) | Dashboard at http://localhost:8000/horizon (open only when `APP_ENV=local`) |
| `scheduler` | Runs scheduled tasks (the nightly GEF data sync, the approvers' daily digest) | |
| `redis` | Queues, cache and locks | |
| `mailpit` | Catches every email the app sends; nothing reaches real inboxes | http://localhost:8025 (`MAILPIT_PORT` in `.env.docker` changes the port) |
| `db` | PostgreSQL 16, as before | |
| `tools` | Composer, tests and lint, run on the code in this folder. Not started by `up` | |

`worker` and `scheduler` run the same image as `app`, so rebuild with `up --build` after code changes, as before.

Horizon needs the PHP extensions `pcntl` and `posix`, which PHP on Windows doesn't have. `composer.json` declares them (`config.platform`), so `composer install` still works on Windows. Horizon itself runs only in Docker, where the image has both.

**If you already have a `.env.docker`**, change these lines to match `.env.docker.example`. Without them the app keeps the `sync` queue and the log mailer:

```text
CACHE_STORE=redis
QUEUE_CONNECTION=redis
MAIL_MAILER=smtp
```

### Tests and lint in Docker

You don't need PHP on your machine. On Linux or macOS, `make setup` does the first run, and `make test` and `make lint` do the rest; `make ci` runs everything GitHub checks. Run `make` to list the commands. On Windows (PowerShell), from the repository root:

```powershell
# Once: build the tools image, install the packages (with the dev tools) and create the test database
docker compose --env-file .env.docker --profile tools build tools
docker compose --env-file .env.docker run --rm tools composer install
docker compose --env-file .env.docker exec db sh -c 'createdb -U "$POSTGRES_USER" gef_platform_test'

# Run the tests (Pest runs the existing PHPUnit tests too)
docker compose --env-file .env.docker run --rm tools php artisan test

# Check the backend code: style (Pint, on the files listed as BACKEND_CODE in the Makefile)
# and static analysis (Larastan, see phpstan.neon)
docker compose --env-file .env.docker run --rm tools vendor/bin/pint --test app/Providers/AppServiceProvider.php app/Providers/HorizonServiceProvider.php app/Models/User.php app/Http/Middleware/UseProxyClientIpHeader.php app/Modules/ProjectPortfolio app/Modules/IdentityAdministration app/Modules/MonitoringEvaluation config/gef_portfolio.php config/gef_sync.php config/gef_staff.php config/trustedproxy.php app/Shared/Contracts/PublicProjectSearch.php app/Shared/Contracts/PublicProjectExport.php app/Shared/DTOs/PublicProjectQuery.php app/Shared/DTOs/PublicProjectFilterOptions.php app/Shared/DTOs/PublicFilterOption.php database/migrations/2026_12_22_190000_create_cycles_table.php database/migrations/2026_12_22_190100_create_agencies_table.php database/migrations/2026_12_22_190200_create_projects_table.php database/migrations/2026_12_22_190300_create_agency_project_table.php database/migrations/2026_12_22_190400_create_project_user_table.php database/migrations/2026_12_23_100000_add_gef_sync_columns_to_projects_table.php database/migrations/2026_12_23_100100_create_sync_runs_table.php database/migrations/2026_12_23_100200_create_sync_run_files_table.php database/migrations/2026_12_23_100300_create_sync_changes_table.php database/migrations/2026_12_23_100400_create_source_snapshots_table.php database/migrations/2026_12_23_100500_create_project_overrides_table.php database/migrations/2026_12_23_100600_create_project_locations_table.php database/migrations/2026_12_23_110000_add_queued_status_to_sync_runs_table.php database/migrations/2026_12_23_110100_add_gef_project_ids_to_sync_run_files_table.php database/migrations/2026_12_23_110200_create_sync_uploads_table.php database/migrations/2026_12_24_100000_add_staff_security_columns_to_users_table.php database/migrations/2026_12_24_100100_create_staff_invitation_tokens_table.php database/migrations/2026_12_24_100200_create_activity_log_table.php database/migrations/2026_12_24_110000_create_agency_user_table.php database/migrations/2026_12_24_110100_add_staff_management_columns_to_users_table.php database/migrations/2026_12_24_120000_add_review_columns_to_sync_changes_table.php database/migrations/2026_12_24_120100_add_gef_value_to_project_overrides_table.php database/migrations/2026_12_24_130000_add_reader_version_to_sync_run_files_table.php database/migrations/2026_12_24_130100_create_gef_disbursements_table.php database/migrations/2026_12_24_130200_create_milestones_table.php database/migrations/2026_12_24_130300_create_reported_disbursements_table.php database/migrations/2026_12_24_130400_create_pir_ratings_table.php database/migrations/2026_12_25_100000_create_gef_results_table.php database/migrations/2026_12_25_100100_create_indicators_table.php database/migrations/2026_12_25_100200_create_indicator_figures_table.php database/migrations/2026_12_25_100300_create_counties_table.php database/migrations/2026_12_25_100400_create_county_project_table.php database/factories/CycleFactory.php database/factories/AgencyFactory.php database/factories/ProjectFactory.php database/factories/UserFactory.php database/seeders/CycleSeeder.php database/seeders/AgencySeeder.php database/seeders/RolesAndPermissionsSeeder.php database/seeders/ReferenceDataSeeder.php tests/Pest.php tests/TestCase.php tests/Feature/Foundation tests/Unit/ArchTest.php tests/Unit/ProjectPortfolio tests/Unit/MonitoringEvaluation tests/Feature/ProjectPortfolio tests/Feature/IdentityAdministration tests/Feature/MonitoringEvaluation
docker compose --env-file .env.docker run --rm tools vendor/bin/phpstan analyse --memory-limit=1G

# Check the packages: composer.json is valid and none has a known security advisory
docker compose --env-file .env.docker run --rm tools composer validate --no-check-publish
docker compose --env-file .env.docker run --rm tools composer audit
```

The `tools` container shares the database container's network, so the tests find PostgreSQL at `127.0.0.1` as they expect. Tests refuse to run unless the database name ends in `_test`. Laravel only needs a `.env` file to exist; if you have none, create an empty one.

`/up` now also checks the database, and Redis when the queue, cache or sessions use it. On Railway, where none of them do, it doesn't need Redis.

### Project data and roles

The migrations create the backend's tables: projects, cycles, agencies, roles and permissions. Then fill in the reference data: the GEF cycles, the 18 GEF agencies, and the five staff roles with their permissions. Do it once per environment, and again after a change to the roles. It creates no users, and running it twice changes nothing:

```powershell
docker compose --env-file .env.docker run --rm tools php artisan db:seed --class=ReferenceDataSeeder
```

On a hosted service, run `php artisan db:seed --class=ReferenceDataSeeder --force` after the migrations.

`GEF_PUBLIC_DATA_SOURCE` sets where the public pages get project data from. Left unset, they use Joshua's sample data wherever it exists (local, testing and `GEF_PREVIEW_MODE=true`) and the database everywhere else. Set it to `database` to see the real tables locally, or to `fixtures` to keep the sample data. Any other value stops the app with an error, so a typo can't go unnoticed. The cycle pages follow the same setting: the sample data has GEF-1 to GEF-8, and the database has the pilot phase and GEF-1 to GEF-9.

### Staff sign-in

Staff sign in at `/admin/login`; `/login` sends them there. After the password the panel asks for a code from an authenticator app, and someone without two-factor is sent to set it up before any staff page opens. Staff join only by invitation: the link sets their password once, within 72 hours. Passwords need at least 12 characters and are checked against known breaches (the check lets the password through if the breach service doesn't answer within 5 seconds).

- After 30 minutes without activity a staff member is signed out. A deactivated account is signed out at its next request.
- After 10 failed sign-ins in 15 minutes an account is paused for 15 minutes, whoever made the attempts.
- Sign-ins, sign-outs, two-factor changes, password changes, invitations and every change made on the Users screen go to the audit log (`activity_log`). The database refuses to change or delete an entry, and no password, code or token is ever written there.

The first super admin is created with a command, which emails them their invitation:

```powershell
docker compose --env-file .env.docker run --rm tools php artisan gef:create-super-admin ict.officer@example.org --name="ICT Officer"
```

Invitations go by email only, so the server needs email first (locally, Mailpit catches it; on a host, see **Email** below). Where the server can't send email, the command stops and changes nothing. Only if email isn't working, add `--show-link`: the command prints the link instead, to pass on privately. Run it again for someone who hasn't joined yet to replace their link. The roles must exist first (see above).

After that, the super admin manages everyone in the panel, under **Users and access**:

- **Users** (super admin only): invite someone with their role, and for agency staff the agencies or projects they work on; send a new invitation; change a role or access; reset two-factor after checking who is asking; deactivate or reactivate. Nobody can change their own account, and the last active super admin can't be deactivated or lose the role. Accounts are never deleted. Invitations and password resets go by email only, and their links are never shown on screen or written to the log. Where mail only goes to the log (`MAIL_MAILER=log`, Laravel's default) or nowhere, the invitation buttons are off and say why, and "Forgot password" makes no link. If the mail server refuses an invitation, nothing changes and the screen says so.
- **Audit log** (OFP approvers and the super admin): search by person, project, event and date, and download the results as CSV, at most 10,000 entries at a time. Each download is itself logged.

Someone whose invitation expired can ask for a new one from the link's page. That emails the super admins, and the Users screen shows the request until a new invitation is sent.

Locally, and only there:

- the emails in `GEF_DEMO_CMS_ADMINS` can enter the panel and the CMS without a role;
- `GEF_LOCAL_SKIP_TWO_FACTOR=true` turns off the two-factor requirement. Anywhere else both settings are ignored.

The CMS screens and `/platform` open only locally and in tests. There, the CMS lets in the emails in `GEF_DEMO_CMS_ADMINS` and the staff whose role can publish news and pages (the content editor, the OFP approver and the super administrator), once they have set up two-factor. Horizon's dashboard at `/horizon` is for the super administrator.

### GEF sync

`php artisan gef:sync` reads GEF's two IATI files with Kenyan projects, the Kenya file and the regional file, and GEF's project database export (below), and applies what changed to the projects (F01). Their addresses are in `config/gef_sync.php`. When GEF's host fails, the sync uses IATI's cached copy of the same file. Run it after the reference data:

```powershell
docker compose --env-file .env.docker run --rm tools php artisan gef:sync --reason="First load"
```

- The first run creates each Kenyan project as a draft. Nothing is published: each new project waits in the review queue (`sync_changes`) for a clerk, who then sends it for approval, and an approver publishes it from Approvals. A project GEF hasn't approved the concept of yet ("Concept Proposed" or "Received by GEF Secretariat" in GEF's database) waits, with a warning on the run, until GEF does.
- Later runs download a file only if it changed, and otherwise report "already up to date". Ordinary changes are applied and logged. Changes to the grant or the status, and to fields staff have corrected, wait for review.
- A project that leaves GEF's feed, both its IATI files and its database export, is flagged, never deleted. A run that would flag more than five at once stops and changes nothing.
- Every run is recorded in `sync_runs`, failed ones too. The command exits with an error when the run fails.

**GEF's project database export (step 3c, D21).** GEF's IATI files miss most of Kenya's projects, regional ones above all, and carry no focal areas. So each run also reads the export behind **Download CSV** on gef.org's project database page: every GEF project, with its countries, focal areas, type, funding source and cycle. gef.org prepares the file when asked, in steps that a browser without JavaScript follows, and the run follows them the same way, about 70 pages with a second's pause between them, so a run takes about five minutes. It goes only to gef.org's own progress pages and export file, over https, and keeps only the cookies gef.org sets for the download. `database_export` in `config/gef_sync.php` holds the link, the country's name as GEF writes it, and a step limit and a time limit. gef.org can't say whether the export changed, so each run downloads it and compares it with the last one. If gef.org fails or the export doesn't look like GEF's, the run fails and changes nothing. After merging step 3c, run `php artisan migrate --force` on the web service.

**Both of GEF's sources (step 3d).** A project is Kenya's when either source lists it, matched on the GEF ID.

- Where both give a field (the title, status, grant and implementing agencies), IATI's files win. While a project IATI has listed is missing from them, or skipped, its IATI values stand.
- The export adds the scope, countries, type, funding source and co-financing, and the focal areas and cycle. It also brings in the projects IATI doesn't list: they have no IATI identifier, description, dates or locations, and their "GEF data as of" date is the day of the run, or none for an uploaded export.
- The export names agencies instead of giving their IATI references. The portal knows three by GEF's spelling ("The World Bank", "Food and Agriculture Organization" and "World Wildlife Fund - US Chapter"); others wait in the review queue, to add under GEF's name.
- Staff set focal areas and the cycle too, so GEF's values are kept beside the portal's (`gef_database_focal_areas`, `gef_database_cycle_id`). The portal follows GEF while it shows GEF's last value, none, or a cycle derived from dates. Where staff chose another, the review queue asks once each time GEF's value changes, and never overwrites theirs.
- `php artisan gef:reconciliation` lists where the two sources differ on a status or grant.

After merging step 3d, run `php artisan migrate --force` on the web service. The next run reads GEF's files and the export again in full, even if GEF hasn't changed them, and brings in the projects only the export lists, about 120 of them, as drafts in the review queue; **Confirm … filled in by GEF** there confirms the ones GEF's database filled in.

**Kenya's money (step 3e).** Most of Kenya's projects are shared with other countries, so the totals count Kenya's money once:

- A national project counts in full.
- A regional or global project counts by the share GEF's IATI files give Kenya, the only source of it. Without that share it is counted and listed apart with its whole grant, and left out of the totals.
- A programme (PFD) never counts, as its projects carry the money.
- A project the export doesn't list counts as national, unless IATI gives Kenya only part of it.

The public home page counts national and regional or global projects separately, and adds up grant and co-financing by this rule; each public project says whether it is national, regional or global, and which countries share it. A project's page in **Projects → Projects** says how it counts, and the list's **In Kenya's totals** filter finds each kind. Step 3e needs nothing run after merging. From then on, regional and global projects can be published without inflating the home page's totals.

**Nightly run.** The scheduler queues a run every night at 02:00 Nairobi time, and the queue worker does it. Locally the `scheduler` and `worker` services do this. A hosted environment needs them too, or at least a nightly cron job; "Background work" below has the steps for Railway. Only one run happens at a time, whether it comes from the command, the schedule or a request from staff. A run that finds another one going waits up to five minutes, then fails.

**Alerts.** The super admins get an email when a run fails, gef.org's export included, when GEF's host was down and IATI's copy was used, when files were uploaded by hand (naming them), and once when GEF's data becomes more than 30 days old. A run that stopped without finishing, for example because the worker died, is marked as failed and reported by the next run or the next night. To send the alerts to other addresses as well, such as an operations mailbox, set `GEF_SYNC_ALERT_EMAILS` to a comma-separated list. Every alert is also written to the log.

**When a source is down** (GEF's host and IATI's copy both, or gef.org), run the sync from files on the server instead. Give a file for each source that is down, and a reason; the run downloads the others. The names are `kenya`, `regional` and `database`, the export. To get the export by hand, open gef.org's project database in a browser, with no filters, and choose **Download CSV**.

```powershell
docker compose --env-file .env.docker run --rm tools php artisan gef:sync --file=kenya=storage/app/private/KE.xml --file=regional=storage/app/private/regional.xml --reason="GEF and IATI down since Monday"
docker compose --env-file .env.docker run --rm tools php artisan gef:sync --file=database=storage/app/private/projects.csv --reason="gef.org down"
```

The files go through the same checks, parser and review rules as a download, and they are kept with the run in `sync_uploads`. Staff upload them on the GEF sync screen instead (below), where only approvers and super admins can.

**The GEF sync screen.** In the panel, under **Projects → GEF sync**, clerks, OFP approvers and the super admin see every run: who started it and why, when GEF generated the files it read, what it found, and why a run failed. **Details** shows each file's source, date and SHA-256.

- **Fetch latest from GEF** queues a run for the worker, with an optional reason. The button is off while a run waits or goes, and for 15 minutes after the last fetch.
- **Retry** on a failed fetch starts a new run, and leaves the failed one as it was.
- **Upload GEF's files** (OFP approvers and the super admin) takes the files of the sources that are down, any of the Kenya file, the regional file and the project database export, and a reason. The run downloads the others.

Each fetch, retry and upload is in the audit log, and the emails about a run link to the screen.

**The review queue.** Under **Projects → Review queue**, the same people decide what the sync left for a person, oldest first; the menu shows how many items wait. Every decision needs a reason, and goes to the audit log under the project.

- **A field GEF changed** (a status or grant change, a field staff corrected, or a field of a project entered by hand): **Accept GEF** shows GEF's value from then on, and removes any correction of the field. **Keep ours** keeps the portal's value as a correction, with GEF's value stored beside it in `project_overrides.gef_value`. The project's own columns always hold what the portal shows, so pages, filters, totals and exports need no lookup; the sync compares GEF's files with the stored GEF value, so it asks again only when GEF changes the field. The IATI identifier always comes from GEF. For the focal areas and the cycle, GEF's value is kept beside the portal's already, so **Keep ours** needs no correction, and the sync asks again only when GEF's value changes.
- **A new project:** **Confirm** records that a clerk checked it against the master list and GEF's website (the details link to the project's GEF page), with the cycle and focal areas they checked. Both come filled in from GEF's project database where it gives them, and focal areas are required; where GEF's database gives none, GEF's sectors are shown as a guide only. A confirmed cycle stays when GEF's dates suggest another, and the queue asks when GEF's database gives another. The project stays a draft for an approver.
- **Confirm N filled in by GEF**, above the list, confirms together, with one reason, the new projects whose cycle and focal areas are still the ones GEF's database gave (G7). Each confirmation goes to the audit log. Projects the person can't reach, or that change meanwhile, are left to confirm one at a time.
- **An agency GEF names that the portal doesn't know:** **Link to an agency** records GEF's IATI reference on an agency the portal has; **Add agency** adds it as a GEF agency. An agency only GEF's database names has no IATI reference, so add it under the name GEF gives. Either way it joins the project, and the same agency waiting on other projects is answered too.
- **A project that left GEF's feed:** **Acknowledge**. It stays, flagged.
- **A project entered by hand** joins the sync once each field that differed from GEF's is decided.

A later sync closes items it has replaced: when GEF changes a value again, only the newest waits. When the nightly run leaves items to review, every active data clerk gets an email; whoever starts a run gets one that links to the queue.

**Projects and publishing.** **Projects → Projects** lists every project the signed-in person reaches, drafts included: clerks, OFP approvers and the super admin see all of them, agency staff see their own, and content editors don't see the screen. Filters pick out drafts or published projects, a cycle, a focal area or projects with none set yet, an agency, the source, and projects with items waiting in the review queue. A project's details show what the portal shows, GEF's database's scope, countries, type and funding source included, mark each field staff corrected, list the corrections with GEF's value and the reason, and link to the project's page on GEF's website. Clerks, OFP approvers and the super admin **Send for approval** a draft, with an optional note; it stays off while anything about the project waits in the review queue. Once an approver approves it in Approvals (below), the project is on the public site, its totals and its CSV export. OFP approvers and the super admin **Unpublish** a project at once, with a reason: it becomes a draft again and keeps everything else. Both go to the audit log.

**Corrections and projects added by hand.** On a project's page, **Propose correction** sends new values for any of the GEF fields the public pages show (title, description, implementing agencies, status, grant, start and end dates) to Approvals, with a reason. Clerks, OFP approvers and the super admin correct any project, and agency staff their own. Nothing changes until an approver approves it; then the project shows the new values, the public site marks each one "Differs from GEF" (`correctedFields` in `PublicProjectData`), and GEF's value is kept beside it, so the sync never overwrites a correction: if GEF changes the field again, the review queue asks. Correcting a field back to GEF's value removes the correction. One correction per project waits at a time, and none while anything about the project waits in the review queue. On the Projects list, clerks, OFP approvers and the super admin add a GEF project the feed doesn't list yet with **New project (not in GEF feed)**: the GEF ID, cycle, title, agencies, status, grant and dates. It is saved as a draft and sent for approval at once; once approved, the public site shows it with `inGefFeed` false. When the feed lists the same GEF ID, the review queue offers to merge them, field by field.

**Focal areas.** GEF's project database gives most projects' focal areas, and the sync fills them in (step 3d above); staff set or change them from GEF's page for the project: Biodiversity, Climate Change, International Waters, Land Degradation, and Chemicals & Waste (`focalAreas` in `PublicProjectData`, which the public projects list filters on). A clerk sets them when confirming a new project or adding one by hand. Afterwards, **Focal areas** on a project's page changes them, for whoever may correct the project: on a draft they are saved at once, as the approver sees them when it is sent for publishing; on a published project the change goes to Approvals, one per project at a time. While a draft waits with an approver to be published, its focal areas wait too. The audit log keeps each change with the focal areas it replaced, the sync changes them only while they are GEF's, and the database accepts only GEF's five. A project's page says whether its focal areas and cycle are GEF's or staff's. For projects confirmed before focal areas existed, filter the Projects list on **Focal area: None set**.

**Progress updates.** A project's **Progress updates** tab lists the updates approvers approved. The public project page shows the one with the latest period under Progress (`PublicProjectProgress`), and its status as the project's implementation status (`implementationStatus` in `PublicProjectData`, which the public projects list filters on). Clerks, OFP approvers and the super admin write one for any project, and agency staff for their own, with **Write progress update**: the period, which has ended by today; a summary in plain text; the milestones reached, chosen from those marked done under **Milestones**; and, if they choose, a status: On track, Some delays or Off track. It goes to Approvals, one per project at a time, and nothing is public until an approver approves it. The public sees the milestones' names as they were when it was sent. An update whose period ends before the one the public page shows is refused, since it would never show, and one reporting a milestone no longer marked done can only be returned. OFP approvers and the super admin **Take off the public site** an update at once, with a reason; the page then shows the latest one left. An approved update can't be changed or deleted, not even in the database: to say something else, write a new one.

**Approvals.** **Projects → Approvals** lists what waits for a decision; the badge counts the items waiting for the signed-in person. Approvers and the super admin see every item on the projects they reach; clerks and agency staff see the kinds of item they may send, on the projects they reach. An item shows what the public sees now beside what they would see once it is approved, and its history. An approver uses **Take to review** before deciding an item, so nobody else works on it at the same time, and **Put back** to leave it for another approver. They then **Approve** it, **Return for changes** or **Reject** it; returning and rejecting need a reason. The window for approving says what approving does. **Send again** sends a returned item as the project is now; for a correction or a progress update it shows what was sent, to change first. Whoever sent an item can **Withdraw** it while it waits or after it was returned. Approve stays off when the project changed after it was sent, or something about it waits in the review queue: return it, so it can be sent again. Nobody approves what they sent (the four-eyes rule). `GEF_APPROVALS_FOUR_EYES=false` lets a single approver approve their own items, labelled as self-approved, but only while fewer than two approvers are active; with two or more the rule is always on. Every step goes to the audit log, and the history can't be changed or deleted, not even in the database.

**Notices.** The bell at the top of the admin panel holds each person's own notices, on every screen. OFP approvers get one when something is sent for approval or sent again. Everyone who sent an item gets one when it is approved, returned or rejected, with the reason or note, and the same by email. At 07:00 Nairobi time each working day, each OFP approver with something to decide gets an email listing what waits, oldest first (`gef:approvals-digest`). An item waiting 5 working days or more is marked overdue in the digest and in Approvals, where the badge turns red and **Show: Overdue** lists such items. Working days are Monday to Friday, less the holidays in `GEF_APPROVALS_HOLIDAYS`: a comma-separated list such as `01-01,12-25,2027-03-26`, where `12-25` means every year. Kenya's public holidays aren't built in, as some move each year. Nobody hears about a project they can't reach, deactivated accounts get nothing, and the super admin doesn't get the approvers' notices. **Users and access → Notices sent** shows approvers and the super admin every notice: to whom, and whether it reached the bell and the inbox, with the mail server's error if it didn't. **Send me a test notice** checks both. Where a queue worker runs, a failed email is tried again after a minute and again after ten; otherwise it is tried once. Either way the failure is logged, and the step the notice was about stands. The record can't be changed or deleted, not even in the database. After anything the public sees for a project changes, the app sends `PublicDataChanged` (`app/Shared/Events`) with the GEF ID, for a future cache of the public pages.

**Tracking a project.** A project's page in **Projects → Projects** has six tabs under its details. **Milestones**: add them, then mark each done (with the date), delayed (with the new date and why; the planned date stays) or cancelled (with why); one planned or delayed past its date shows "Late". **Progress updates**: what the public page shows of them (above). **Disbursement**: the total the agency reports by a date, beside GEF's payments by the same date and the share of the grant; below it, GEF's payments as its files list them, with the running total (a negative amount reverses an earlier payment). **Results**: the indicators the project measures, each with a unit and, where known, a baseline and target; the agency's figures for each, by date, with where they come from; and below them GEF's results (core indicators with GEF's target and actual, for GEF's newer projects), any of which **Track** adds to the indicators with GEF's values. A missing target or figure is flagged, never read as zero. **PIR ratings**: each year's development objective, implementation progress and risk, on GEF's scales, for PIR years (July to June) that have ended. **Counties**: the counties the project works in, which staff choose; GEF's files give only places with coordinates, listed there as a guide. The projects list filters by county. For a regional project GEF's figures cover every country. Clerks, OFP approvers and the super admin change any project's tables, agency staff those of the projects they reach, and content editors none. Changes save at once, without approval, and the audit log keeps each one with what it was before (UJ5). The migration adds Kenya's 47 counties, so no seeder needs to run. After this version is deployed, the next sync downloads GEF's files in full even if they haven't changed, so every project gets its payments and results.

**Dashboard.** The admin panel's home page shows OFP approvers and the super admin the portfolio's figures: projects, GEF grant to Kenya, co-financing and the amount disbursed, in total and by cycle, by focal area and by implementing agency. The amounts are Kenya's money, as on the public home page (step 3e): a regional or global project's grant, co-financing and disbursement count by Kenya's share. Regional or global projects without that share, and programmes, are counted apart with their whole grants, in two headline figures and each table's **Listed apart** column; the headline figures open the Projects list with just those projects. They count every project in the portal, drafts included, so they can be checked against the master list; the headline figures give the published projects' totals beside them, which match the public home page, and each table can count only published projects. A disbursed figure is the agency's latest total under **Disbursement**, or else the sum of GEF's payments, and each line says which it used and the oldest date among them. Amounts are exact to the cent; a project without an amount is counted, not taken as zero. A project with several focal areas or agencies counts under each, with all its amounts. Each line opens the Projects list with its projects. Other roles see the home page as before. The figures need the `dashboard.view` permission: after merging step 10b, run `php artisan db:seed --class=RolesAndPermissionsSeeder --force` on the web service; until then nobody sees them.

**Risk flags.** The portal flags a project under implementation when its data shows a risk, by three rules, the OFP's defaults until it confirms them: past the midpoint of its dates with less than half its GEF grant disbursed (by the dashboard's disbursed figure); a milestone marked delayed, or still planned after its date; and a latest PIR that rates the development objective or the implementation progress moderately unsatisfactory or worse. Each flag says why it was raised. The portal checks every project after each GEF sync, a project as soon as its milestones, disbursement figures, PIR ratings, stage, dates or grant change, and every project every night at 03:00 Nairobi time (`gef:risk-flags`), which catches what time alone brings. A flag stays open, with the latest reason, while the risk is there, and clears itself, saying why, once it isn't: nobody dismisses one. The dashboard lists the open flags, and the projects under implementation that a rule can't check fully, with what each lacks, such as milestones or PIR ratings. A project's **Risk flags** tab has its flags, open and cleared. On Mondays at 07:00 Nairobi time, each OFP approver gets an email with the week's new and cleared flags, what is open, what waits in Approvals and the week's GEF syncs (`gef:risk-digest`), once a week however often it runs. Only OFP approvers and the super admin see flags, and only on projects they can reach. The database keeps every flag: none can be deleted, and a cleared one can't change. After merging step 10c, run `php artisan migrate --force`, then `php artisan gef:risk-flags` once, on the web service.

**Update requests.** While a project has open risk flags, an OFP approver can ask the agency staff who reach it for an update, with **Request update** on the project's **Update requests** tab. The approver says what they need, from a message the portal drafts from the open flags, and a due date: 14 days ahead unless they change it, and no more than a year. The request goes to those staff in their bell and by email. The button stays off, saying why, when the project has no open flags, when nobody at its agencies has an account yet, or while a request is open: one at a time for each project. One of the staff marks it done, saying what they updated, and the approver who asked hears back in their bell and by email, or the other approvers if that one can no longer ask. The **Update requests** page lists the requests on the projects each reader reaches, open ones first. Its count turns red once one is overdue, and the approvers' Monday email counts the open and overdue requests. Requests can't be changed, cancelled or deleted, and a done one stays done. Requests need the `updates.request` and `updates.answer` permissions: after merging step 10d, run `php artisan migrate --force`, then `php artisan db:seed --class=RolesAndPermissionsSeeder --force`, on the web service. Until the seeder runs, nobody can send or answer one.

**STAR.** The dashboard's **STAR** table shows, for each GEF cycle from GEF-5, Kenya's STAR allocation for Biodiversity, Climate Change and Land Degradation, what the cycle's projects have programmed, and what is left, with how many of its projects still lack their STAR use. An OFP approver sets each cycle's allocation there, from GEF's letter on the cycle's allocations, leaving an area empty until it is known. A project's STAR use, by focal area, agency fees and project preparation grants included, is entered from its GEF documents, with **STAR use** on its page or from the dashboard's **STAR use not entered** list. For a national project in one STAR focal area, its GEF grant is filled in to start with, to check. Projects GEF's project database lists as funded from the LDCF, SCCF, CBIT, GBFF or NPIF, and programmes, whose projects carry their STAR use, are left out of STAR on their own (step 3e); a project from several trust funds stays in. Enter 0 everywhere for any other project funded outside STAR. What is programmed is the sum of the STAR use entered, drafts included, so a project without it counts as nothing, and the table says how many there are. Only OFP approvers and the super admin see STAR, on the projects they reach, and the audit log keeps every change. Entering figures needs the `star.manage` permission: after merging step 10e, run `php artisan migrate --force`, then `php artisan db:seed --class=RolesAndPermissionsSeeder --force`, on the web service. Until the seeder runs, approvers see STAR but can't enter anything.

**Reconciliation.** `php artisan gef:reconciliation` lists the projects in the portal but not in GEF's feed, the new ones in the feed that a clerk hasn't checked against the master list yet, the ones in the feed that the sync skipped or that wait for GEF to approve their concept, and the ones whose status or grant differ between GEF's IATI files and its project database, where the portal shows IATI's. Add `--csv` for a spreadsheet.

The settings are in `config/gef_sync.php`: the time of the nightly run, the 15-minute wait between fetches by staff (O7), the longest a run may take, and when data counts as old.

### Checks on GitHub

Every pull request, and every push to `main`, runs two checks (`.github/workflows/ci.yml`):

| Check | What it does |
|---|---|
| Lint, audit and tests | Builds the `tools` image and runs `make ci`: Pint and Larastan on the backend code, `composer validate` and `composer audit`, then the tests |
| Production image builds | Builds the Dockerfile's last stage, the one Railway deploys |

`make ci` leaves out the tests that already failed when CI was added. They are listed as `KNOWN_FAILURES` in the Makefile; delete a name there once its test passes. `make test` still runs every test.

A new security advisory for any package fails the audit, even in a pull request that didn't touch that package. Update the package to fix it, for example `composer update -w guzzlehttp/guzzle`.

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

Then open **http://localhost:8000/portal**. Staff sign in at **http://localhost:8000/admin/login** (http://localhost:8000/login sends you there), and the Filament panel is at **http://localhost:8000/admin**.

The app boots with `RUN_MIGRATIONS=true` in the **local** environment example, which initializes tables on the new Docker PostgreSQL volume. This does not copy existing data from your Windows PostgreSQL database. Your existing local database is left alone.

Create the local demonstration user interactively:

```powershell
docker compose --env-file .env.docker exec app php artisan gef:demo-user
```

For local CMS administrator access, edit **the private** `.env.docker` file to set `GEF_DEMO_CMS_ADMINS` to the email of your newly created user, then restart. At your first sign-in the panel asks you to set up two-factor with an authenticator app; to skip that locally, also set `GEF_LOCAL_SKIP_TWO_FACTOR=true`.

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
SESSION_SECURE_COOKIE=true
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

**Visitor addresses behind a proxy.** Railway's edge proxy sits in front of every request. Where Railway runs the app (it sets `RAILWAY_ENVIRONMENT_ID`), the app trusts that proxy and takes each visitor's address from its `X-Real-IP` header, so limits such as the CSV download's count per visitor. Nothing needs setting. On any other host no proxy is trusted until `TRUSTED_PROXIES` is set (`*`, or the proxies' addresses), plus `TRUSTED_PROXY_CLIENT_IP_HEADER` if the proxy gives the address in a header other than `X-Forwarded-For`; see `config/trustedproxy.php`. Requests over Railway's private network skip the edge and can claim any address, so keep only this app's own services in its Railway environment.

**Staff accounts.** After merging the staff sign-in change (step 5a), run `php artisan migrate --force` on the web service, then `php artisan db:seed --class=ReferenceDataSeeder --force` if the roles aren't there yet, then set up email (below) and create the first super admin: `php artisan gef:create-super-admin <email> --name="<full name>"`, which emails them their invitation. They set a password, sign in at `/admin/login` and set up two-factor. Invitation links are signed for the `https://` address, so the app must see requests as HTTPS: on Railway it does, because it trusts Railway's proxy (above); on another host set `TRUSTED_PROXIES`, or every invitation link answers 403.

For **Render**, select Docker as the runtime; its default port environment is also handled. Use an external durable PostgreSQL provider as needed. Do not assume a free host retains local media files after redeployment.

**Migrations:** Do not run them automatically on every public deployment. Apply migrations separately during a maintenance/one-off task. For an initial single-instance setup only, `RUN_MIGRATIONS=true` can temporarily be enabled; turn it off afterward. Back up an existing database before schema changes.

**CMS uploads:** The local Compose stack persists `storage/` in the `app_storage` volume. Cloud storage may be ephemeral or require an attached paid volume. Before publishing real media, configure durable storage (for example S3-compatible storage) and review the application media paths.

**Background work:** The local Compose stack runs queued jobs in the Horizon `worker` with Redis, and scheduled tasks in `scheduler`. The cloud settings above keep `QUEUE_CONNECTION=sync`, which runs a queued job straight away in the process that queued it. Without more services, the hosted app has no nightly GEF sync, and the GEF sync screen's "Fetch latest from GEF" and uploads run inside the web request, so the page waits until the run ends, about five minutes while gef.org prepares its export, and Railway's proxy may give up first. Neither setup below needs Redis. A sync can take up to 30 minutes (`gef_sync.job_timeout_seconds`, 1800), so keep the queue's `retry_after` longer than that: it is 1900 seconds by default, and if `REDIS_QUEUE_RETRY_AFTER` or `DB_QUEUE_RETRY_AFTER` is set on Railway, it must be above 1800.

On Railway, a service's custom start command replaces the image's entrypoint, so every start command below begins with `gef-entrypoint`: it checks `APP_KEY`, creates the storage folders and rebuilds the config cache. `runuser -u www-data --` then runs the command as the web server's user instead of root, as the local worker does. Add each service to the project with **+ New → GitHub Repo**, from this repository, and copy the web service's variables into it with the Variables tab's **Raw Editor**: it needs the same `APP_KEY` and database settings. These services serve no pages, so give them no health check path and no public domain.

*Without a worker: one cron service.* This was the setup until the GEF sync screen existed, and it still keeps the data current at night. It runs the sync once a night and stops; Railway bills it only while it runs. Keep `QUEUE_CONNECTION=sync`.

| Setting | Value |
|---|---|
| Custom Start Command | `gef-entrypoint runuser -u www-data -- php artisan gef:sync --reason=nightly-cron` |
| Cron Schedule | `0 23 * * *` (Railway schedules in UTC; 23:00 UTC is 02:00 in Nairobi) |

Railway doesn't promise to start a cron job to the minute, and it skips a run while the previous one is still going.

The approvers' daily digest (step 9d) needs a second cron service in this setup, with the start command `gef-entrypoint runuser -u www-data -- php artisan gef:approvals-digest` and the schedule `0 4 * * 1-5` (04:00 UTC is 07:00 in Nairobi). It sends each approver at most one digest a day, however often it runs.

The risk flags (step 10c) need two more in this setup: the nightly check, with the start command `gef-entrypoint runuser -u www-data -- php artisan gef:risk-flags` and the schedule `0 0 * * *` (00:00 UTC is 03:00 in Nairobi), and the approvers' weekly summary, with `gef-entrypoint runuser -u www-data -- php artisan gef:risk-digest` and `0 4 * * 1` (Mondays, 07:00 in Nairobi). Running either again changes nothing, and the summary goes once a week.

*With the GEF sync screen (step 6): a worker and a scheduler.* Set `QUEUE_CONNECTION=database` on every service, the web service included, so the queue lives in PostgreSQL's `jobs` table. Then replace the cron service with these two, each with the restart policy **Always**:

| Service | Custom Start Command |
|---|---|
| Worker | `gef-entrypoint runuser -u www-data -- php artisan queue:work database --tries=1` |
| Scheduler | `gef-entrypoint runuser -u www-data -- php artisan schedule:work` |

The scheduler sends the approvers' digests and runs the nightly risk check too, so drop those cron services. Keep only one of the two setups, or the sync runs twice a night. Either way, run `php artisan migrate --force` on the web service after merging a change with migrations. The sync's alerts reach the Railway logs, and go by email once email is set up (below); `GEF_SYNC_ALERT_EMAILS` adds addresses.

**Email.** Invitations and password-reset links go by email only, so nobody can be invited until the portal can send email. Until then, Approvals' notices reach the bell only, and Notices sent marks their emails as not sent. Railway blocks outbound SMTP except on its Pro plan, so on Railway the portal sends through the API of [Resend](https://resend.com), an email service:

1. In Resend, add a domain whose DNS you control, preferably a subdomain such as `mail.example.org`, and add the DNS records Resend lists at that domain's DNS host. Wait until Resend shows the domain as verified. Until then Resend delivers only to the Resend account's own address.
2. Create an API key with sending access only, limited to that domain.
3. On every Railway service (web, worker and scheduler: the worker sends the queued emails), set `MAIL_MAILER=resend`, `RESEND_API_KEY` (the key; keep it only in Railway's variables), `MAIL_FROM_ADDRESS` (an address on the verified domain, such as `no-reply@mail.example.org`) and `MAIL_FROM_NAME`.
4. Redeploy, then invite someone from the Users screen, or run `gef:create-super-admin`.

Resend's free plan sends 100 emails a day. Without `RESEND_API_KEY` the portal counts email as not set up. If Resend refuses an email, for example because of a wrong key or a from address on an unverified domain, the invitation isn't sent, nothing changes, and Resend's reason is in the log. On a host that allows SMTP, set `MAIL_MAILER=smtp` with `MAIL_HOST`, `MAIL_PORT` (usually 587), `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME` instead. Resend receives staff names and email addresses, so the production mail service is for O9, checked against O2.

## Critical limitation: current demonstration routes are local-only

As written in the uploaded application, the `/portal` presentation and the `/platform` workspace are deliberately registered only when Laravel runs in `local` or `testing`, and so are the CMS screens in the admin panel. Deploying with `APP_ENV=production` **will not expose those routes**. Staff sign-in at `/admin/login` works everywhere, and `/login` redirects there. The default `/` URL displays the Laravel welcome view. This Docker change preserves that restriction deliberately.

**Do not simply switch a public web service to `APP_ENV=local`**, because that would also expose local-only demonstration authentication and fixtures. Before showing the platform to external stakeholders, implement a proper staging access policy and an environment-aware presentation feature flag, and then test them.

## Verification status

The project source and container-related files were inspected. PHP syntax validation, shell syntax validation and targeted package/guard checks were performed while preparing this patch. No Docker daemon is available in the authoring environment, so **the complete Docker build, PostgreSQL initialization and browser smoke test have not yet run**. Your first `docker compose up --build` will provide the actual end-to-end verification.
