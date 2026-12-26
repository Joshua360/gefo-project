<?php

namespace App\Modules\IdentityAdministration\Access;

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\IdentityAdministration\Enums\Role;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;

/**
 * Who may reach the signed-in parts of the portal (F07, step 5). Every answer
 * starts from the same rule: a deactivated account reaches nothing.
 */
final class StaffAccess
{
    public function __construct(
        private readonly TwoFactorRequirement $twoFactor,
        private readonly Application $app,
        private readonly Repository $config,
    ) {}

    /**
     * The admin panel: an active account with a role. On local machines,
     * Joshua's demo CMS administrators (GEF_DEMO_CMS_ADMINS) too.
     */
    public function canEnterPanel(User $user): bool
    {
        return ! $user->isDeactivated()
            && ($user->roles->isNotEmpty() || $this->isLocalDemoAdmin($user));
    }

    /**
     * The `gef-demo-cms` gate (step 5, decision 3): an active account with
     * two-factor set up that may publish news and pages.
     */
    public function canManageCms(User $user): bool
    {
        return ! $user->isDeactivated()
            && $this->twoFactor->isMetBy($user)
            && ($user->checkPermissionTo(Permission::CmsPublish->value) || $this->isLocalDemoAdmin($user));
    }

    /** The Users screen (UJ9): users.manage, which only the super admin has. */
    public function canManageUsers(User $user): bool
    {
        return $this->allows($user, Permission::UsersManage);
    }

    /** The Audit log screen: audit.view, for OFP approvers and the super admin. */
    public function canViewAuditLog(User $user): bool
    {
        return $this->allows($user, Permission::AuditView);
    }

    /**
     * The portfolio's figures on the admin panel's dashboard (step 10b):
     * dashboard.view, for OFP approvers and the super admin.
     */
    public function canViewDashboard(User $user): bool
    {
        return $this->allows($user, Permission::DashboardView);
    }

    /**
     * Kenya's STAR allocations on the dashboard (step 10e): star.manage, for
     * OFP approvers and the super admin. A project's STAR use also needs the
     * project to be one the user reaches (ProjectPolicy::setStarUse).
     */
    public function canManageStar(User $user): bool
    {
        return $this->allows($user, Permission::StarManage);
    }

    /** The queue dashboard (/horizon): the super admin, after two-factor. */
    public function canViewHorizon(User $user): bool
    {
        return ! $user->isDeactivated()
            && $this->twoFactor->isMetBy($user)
            && $user->hasRole(Role::SuperAdmin->value);
    }

    /**
     * A staff screen or button that needs one permission: an active account,
     * with two-factor where it is required, holding the permission. Which
     * projects it applies to is Project::scopeVisibleTo's question.
     */
    public function allows(User $user, Permission $permission): bool
    {
        return ! $user->isDeactivated()
            && $this->twoFactor->isMetBy($user)
            && $user->checkPermissionTo($permission->value);
    }

    /**
     * The email list only counts where Joshua's previews run: local machines
     * and the test suite, never on Railway or in production.
     */
    private function isLocalDemoAdmin(User $user): bool
    {
        if (! $this->app->environment(['local', 'testing'])) {
            return false;
        }

        $emails = $this->config->get('gef_demo_auth.cms_admin_emails', []);

        return is_array($emails) && in_array(EmailAddress::normalise($user->email), $emails, true);
    }
}
