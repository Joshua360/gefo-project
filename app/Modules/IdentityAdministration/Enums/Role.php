<?php

namespace App\Modules\IdentityAdministration\Enums;

/**
 * The staff roles from the user journeys (build plan D11). Public visitors
 * have no account, so they have no role here.
 *
 * permissions() is the access table: change it there and in the user
 * journeys together, then run the RolesAndPermissionsSeeder.
 */
enum Role: string
{
    case DataClerk = 'data_clerk';
    case AgencyStaff = 'agency_staff';
    case OfpApprover = 'ofp_approver';
    case ContentEditor = 'content_editor';
    case SuperAdmin = 'super_admin';

    public function label(): string
    {
        return match ($this) {
            self::DataClerk => 'Data clerk',
            self::AgencyStaff => 'Agency staff',
            self::OfpApprover => 'OFP approver',
            self::ContentEditor => 'Content editor',
            self::SuperAdmin => 'Super admin',
        };
    }

    /** @return list<Permission> */
    public function permissions(): array
    {
        return match ($this) {
            // Clerks work across the whole portfolio (UJ3).
            self::DataClerk => [
                Permission::ProjectsAccessAll,
                Permission::ProjectsViewInternal,
                Permission::ProjectsEditTracking,
                Permission::ProjectsProposeCorrection,
                Permission::DocumentsViewRestricted,
                Permission::DocumentsUpload,
                Permission::SyncFetch,
                Permission::SyncResolve,
            ],
            // The same project work as a clerk, but only on assigned projects (UJ4).
            self::AgencyStaff => [
                Permission::ProjectsViewInternal,
                Permission::ProjectsEditTracking,
                Permission::ProjectsProposeCorrection,
                Permission::DocumentsViewRestricted,
                Permission::DocumentsUpload,
                Permission::UpdatesAnswer,
            ],
            self::OfpApprover => [
                Permission::ProjectsAccessAll,
                Permission::ProjectsViewInternal,
                Permission::ProjectsEditTracking,
                Permission::ProjectsProposeCorrection,
                Permission::ProjectsPublish,
                Permission::DocumentsViewRestricted,
                Permission::DocumentsUpload,
                Permission::SyncFetch,
                Permission::SyncResolve,
                Permission::SyncUploadFile,
                Permission::CmsPublish,
                Permission::AuditView,
                Permission::DashboardView,
                Permission::UpdatesRequest,
                Permission::StarManage,
            ],
            // News, pages and the community; no project data (UJ1, UJ2).
            self::ContentEditor => [
                Permission::CmsPublish,
                Permission::CommunityModerate,
            ],
            self::SuperAdmin => Permission::cases(),
        };
    }
}
