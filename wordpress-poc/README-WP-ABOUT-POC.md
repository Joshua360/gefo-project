# GEF WordPress About page - local editing proof of concept

This is **only** for `feature/f06-wordpress-portal`, using the already-installed WordPress instance at `http://localhost:8090`. It **does not** alter Laravel's `/portal`, `/cms/admin`, PostgreSQL, or any existing WordPress pages.

## Install theme enhancement

1. Extract `GEF_WordPress_About_Page_POC_Local_2026-12-29.zip` to a temporary folder (do not unzip into the app directly).
2. Run the guarded installer from the existing `C:\Users\USER\Desktop\gef-platform\wordpress-poc` directory:

```powershell
cd "C:\Users\USER\Desktop\gef-platform\wordpress-poc"
$zip = Join-Path $env:USERPROFILE 'Downloads\GEF_WordPress_About_Page_POC_Local_2026-12-29.zip'
$stage = Join-Path $env:TEMP 'gef-wordpress-about-phase2'
Expand-Archive -LiteralPath $zip -DestinationPath $stage -Force
php (Join-Path $stage 'apply.php') (Get-Location).Path --check
```

Proceed **only** when it reports `CHECK PASS`:

```powershell
php (Join-Path $stage 'apply.php') (Get-Location).Path
docker compose restart wordpress
```

If it reports `CONFLICT`, **stop**; the theme has local edits that need to be reviewed and merged. The installer never overwrites conflicting changes, and creates file backups in the Git-ignored `.gef-poc-backups` directory.

## Set up WordPress

In `http://localhost:8090/wp-admin`:

1. Appearance > Themes: activate **GEF Portal Proof of Concept**, if not already active.
2. Settings > General: optionally set **Site Title** to `GEF Kenya` and **Tagline** to `Projects National Portal`.
3. Settings > Permalinks: choose **Post name** and save. This gives `/about/` instead of `?page_id=...`.

## Create the About page (two options)

**Option A - One-time seed, best for an empty WordPress site:**

From the existing `wordpress-poc` folder, run:

```powershell
docker compose cp .\scripts\seed-about.php wordpress:/tmp/gef-seed-about.php
docker compose exec -T wordpress php /tmp/gef-seed-about.php
```

The script creates one **published** About page using the complete GEF native Gutenberg layout. It *does not* overwrite any About page that already exists. It refuses to run if the local GEF theme is not active or if WordPress is not configured as a local environment.

**Option B - Manual insertion (existing About page):**

1. Go to Pages > Add New, or edit your existing About page.
2. Click the Block Inserter (`+`) > **Patterns** > **About** (or **Featured**).
3. Choose **GEF - Complete About Page**. The pattern contains an introduction, image, three feature cards, information banner, and closing section.
4. Click **Publish** (new page) or **Update** (existing page). Keep the slug as `about`.

For the template image: click the photo, choose **Replace**, and select from **Open Media Library** or **Upload**. Both are native WordPress features.

**Important:** Don't insert the entire pattern into an About page that already contains the same sections unless you intend to duplicate them. The seed script will *not* alter an existing page.

## Acceptance checks

- Open `http://localhost:8090/about/` (or the URL printed by the seeder).
- In Pages > About > Edit, change the main heading and press **Update**. Confirm the new text appears immediately on refresh.
- Click the image > Replace > Open Media Library; choose a different photo. Press Update and verify it appears on the public page.
- Add a block below the feature cards, reorder blocks in List View, and press Update. Confirm the layout remains responsive.
- Check the page on desktop and phone-width browser view. Confirm images are displayed and the navigation is usable.
- Confirm your Laravel `http://127.0.0.1:8000/portal/about` still serves the original Laravel page; the two apps are separate for now.

## Limitations

- Gutenberg editing is the focus. WP `/portal` reverse-proxy routing, `/cms/admin`, Laravel API integration, SSO and migration of published Laravel content are **not implemented** in this phase.
- The initial wind-farm image is an **illustrative asset already in the provided GEF Laravel repository**, not evidence for a specific Kenyan project. Replace it with an approved photograph before public release.
- No WordPress database or Docker volumes are included in Git. Do not run `docker compose down -v` when stopping the POC.
- Full WordPress authenticated browser testing is performed on your local Docker instance, not by this installer.
