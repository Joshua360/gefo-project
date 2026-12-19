# Notes for coding assistants

The GEF Integrated Platform for Kenya is one Laravel 13 and Filament 5 application on PostgreSQL. Joshua builds the public portal and the CMS (tracker module F06). The backend team builds the rest (F01 to F05, and F07). `README.DOCKER.md` has the setup and the commands.

- **Modules.** Code is grouped by tracker module under `app/Modules/`, for example `PublicPortal`. Code both teams use is in `app/Shared/`.
- **The seam between the teams.** Public pages read data only through the interfaces in `app/Shared/Contracts`, which return the read-only DTOs in `app/Shared/DTOs`. Both teams agree a contract change before making it.
- **Run PHP in Docker.** Use the `tools` service for Composer, tests and lint: `make test` and `make lint`, or the commands in `README.DOCKER.md`. The app, worker and scheduler run the image built from `Dockerfile`, so rebuild it after code changes.
- **Database.** PostgreSQL, not MySQL or SQLite. Tests use `gef_platform_test`, as set in `phpunit.xml`, and refuse to run against any other database.
- **Before you finish.** `make ci` must pass: it runs the same lint, package audit and tests as the GitHub checks on every pull request.
- **Deployment.** Railway builds the last stage of `Dockerfile`. Keep that stage deployable, and don't make the app depend on Redis there.
- **Agent tooling.** Don't install Laravel Boost or other assistant tooling, and don't download and run installers, unless the team asks for it.
