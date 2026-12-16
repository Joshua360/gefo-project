# GEF Projects National Portal — client demonstration

**Scope:** F06 Public Portal & CMS within one integrated Laravel/PostgreSQL platform. Local development prototype, not the production portal. Estimated presentation duration: 12–15 minutes. Use the actual application, not screenshots, wherever possible.

## Before the meeting

- Run `php artisan gef:demo-check --require-home` (omit the option if using `/portal`). Resolve failures before presenting.
- Run the feature tests in `F06_PHASE_3D.md` and confirm PostgreSQL test isolation before running the database-backed auth tests.
- Start the local application and keep its terminal open. Verify the GEF public homepage, assets, login, regular-member denial, admin CMS, and logout.
- Sign out of all demo sessions. Use a private browser window for the regular member. Have a separate administrator account available; use a password manager or type the password off-screen.
- Check desktop and a narrow mobile viewport, using the browser developer tools. Verify the main menu, gallery modal, FAQ accordion, and project filters. Keep development-preview labels visible.
- Have a local backup of the presentation build. Do not show .env, terminal secrets, real personal information or the development database to the audience.

## Live walkthrough

| Time | Screen | Demonstrate / explain |
|---|---|---|
| 0:00–1:30 | `/` or `/portal` | Introduce the national portal, focal areas, shared architecture and sample portfolio metrics. State the data is synthetic. |
| 1:30–3:00 | `/portal/cycles` | Browse cycles, select GEF-8, display two sample projects. Demonstrate that the list is filtered. |
| 3:00–4:30 | `/portal/projects` | Search `Climate`, clear the filter, then search `DEMO-001`. Open the project. |
| 4:30–6:00 | `/portal/projects/DEMO-001` | Walk through project profile, separate approval and implementation statuses, finance, dates, illustrative progress, document metadata and insights. Explain the F01/F02/F03/F05 integration boundaries. |
| 6:00–7:00 | `/portal/news`, `/portal/gallery`, `/portal/documents` | Open a sample article, expand a gallery illustration, filter documents by `briefing`. File downloads and official editorial content are not yet connected. |
| 7:00–8:00 | `/portal/community`, `/portal/help` | Show forum and poll previews, contact form and help. No public submissions or votes are accepted. |
| 8:00–9:30 | `/login`, `/members` | Sign in as the administrator (credentials off-screen). Show the authenticated session, shared workspace, project portfolio and read-only profile. |
| 9:30–11:30 | `/cms-preview`, `/cms-preview/pages/home/edit` | Show editorial dashboard and page editor. Type a sample title, inspect the on-screen preview, reset or refresh. Explain that it is not saved or published. |
| 11:30–13:00 | `/cms-preview/media`, `/cms-preview/publishing`, `/cms-preview/analytics` | Show media browsing, approval queue and illustrative analytics. Explain future F03 media, F04 approval and F05 insights integrations. |
| 13:00–14:00 | Private browser: `/login`, `/cms-preview` | Sign in as a regular member; show that the CMS is absent from navigation and direct CMS access returns 403. Sign out and show a protected URL redirects to login. |
| 14:00–15:00 | Public homepage | Summarise achieved progress and agree content, design, workflow and access decisions for the next implementation stage. |

## Suggested introduction

Today we are demonstrating the first integrated user experience for the GEF Projects National Portal, focusing on the public portal and content management module. The Laravel application, PostgreSQL database and shared authentication foundation are in place. The public website and administration screens now provide a navigable preview of how the platform will present environmental project information and support editorial work. The portfolio records and editorial workflows shown today are demonstration examples; verified data and live module integrations will be connected in the subsequent implementation phases.

## What is actually functional vs illustrative

| Area | Demonstration status |
|---|---|
| Laravel modular architecture and PostgreSQL | Configured in local environment; verify with the readiness command. |
| Shared email/password authentication, logout, profile, CMS access checks | Working authentication scaffold with temporary local administrator allowlist; formal F07 role integration pending. |
| Public homepage and 15 public routes | Interactive frontend with read contracts and synthetic records. |
| Directory filters, search, cycle browsing, sample project details | Working against the sample dataset, not live national project data. |
| CMS pages, editor, news, banners, media, menus, approvals and analytics | Navigable frontend; editor preview/filter/viewer work in browser. No editorial saving, uploading or publishing. |
| Community and contact | Non-submitting interface previews. |
| Integration with other six modules | Interfaces and architecture prepared; real module implementations and approved data contracts remain dependencies. |
| Branding | GEF-inspired colour scheme and conceptual illustrations; official logos, photography and content require approval. |

## Client feedback to capture

1. Confirm site structure, key public pages, focal area presentation and project profile fields.
2. Approve official branding assets, typography, photographs, editorial copy and public contact details.
3. Confirm the authoritative project register, GEF-cycle mapping, data owner, publication rules and public fields.
4. Agree editor/reviewer/publisher role boundaries and shared F04 approval workflow.
5. Confirm document access rules, media ownership, member profile, moderation and contact/enquiry requirements.
6. Record client feedback as approved / revise / pending, with responsible module and target delivery milestone. Do not mark draft features as delivered.

## Next phase after the demo

Phase 4 — PostgreSQL-backed CMS using migrations, revision history, draft/preview/published lifecycle and the agreed shared Filament administration panel. Establish approved data ownership and F07 roles before implementing persistent edits; connect publishing to F04 and document/media handling to F03. Then complete community functions, live cross-module integrations, and production security, accessibility and deployment testing. The local demo scaffold must not become a production authentication or publication system.
