<?php

namespace App\Modules\IdentityAdministration\Enums;

/**
 * What a signed-in user may do, from the access table in the user journeys
 * (build plan D11). A permission says what someone can do; which projects they
 * can do it to is decided separately (see Project::scopeVisibleTo).
 *
 * The names contain a dot so they never match a policy method name: the
 * permissions package answers "yes" to any Gate check whose name is a
 * permission the user holds, which would skip the policy's project check.
 */
enum Permission: string
{
    /** Reach every project, not only the ones the user is assigned to. */
    case ProjectsAccessAll = 'projects.access_all';

    /** See a project's internal page, with its tracking data. */
    case ProjectsViewInternal = 'projects.view_internal';

    /** Edit tracking data: milestones, ratings and disbursements. */
    case ProjectsEditTracking = 'projects.edit_tracking';

    /** Propose a correction to a field that comes from the GEF. */
    case ProjectsProposeCorrection = 'projects.propose_correction';

    /** Approve and publish project content. */
    case ProjectsPublish = 'projects.publish';

    case DocumentsViewRestricted = 'documents.view_restricted';

    /** Upload reports and documents. They go for review unless the user can also publish. */
    case DocumentsUpload = 'documents.upload';

    /** Press "Fetch latest from GEF". */
    case SyncFetch = 'sync.fetch';

    case SyncResolve = 'sync.resolve';

    /** Upload a GEF file by hand when the GEF's server is down. */
    case SyncUploadFile = 'sync.upload_file';

    /** Publish news and pages. */
    case CmsPublish = 'cms.publish';

    /** Moderate the forum and run polls. */
    case CommunityModerate = 'community.moderate';

    case AuditView = 'audit.view';

    /** See the dashboard: the portfolio's totals (step 10b), and later its risk flags and STAR. */
    case DashboardView = 'dashboard.view';

    /** Ask the agency staff who reach a flagged project for an update (step 10d). */
    case UpdatesRequest = 'updates.request';

    /** Mark a request for an update done, on a project the user reaches (step 10d). */
    case UpdatesAnswer = 'updates.answer';

    /** Enter Kenya's STAR allocations and each project's STAR use, on projects the user reaches (step 10e). */
    case StarManage = 'star.manage';

    /** Invite users, give them roles, and change settings. */
    case UsersManage = 'users.manage';
}
