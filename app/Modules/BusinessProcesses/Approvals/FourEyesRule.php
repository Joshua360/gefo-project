<?php

namespace App\Modules\BusinessProcesses\Approvals;

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Role;
use Illuminate\Contracts\Config\Repository;

/**
 * UJ6: nobody approves what they sent. The rule is on unless the server's
 * GEF_APPROVALS_FOUR_EYES setting turns it off, and even then it stays on
 * while the OFP has two or more active approvers, so it can only lapse
 * where it can't be kept. Each self-approval is labelled in the item and in
 * the audit log.
 */
final readonly class FourEyesRule
{
    public function __construct(private Repository $config) {}

    public function applies(): bool
    {
        return $this->switchedOn() || $this->activeApprovers() >= 2;
    }

    /** Active accounts with the OFP approver role. The super admin isn't counted. */
    public function activeApprovers(): int
    {
        return User::role(Role::OfpApprover->value)->whereNull('deactivated_at')->count();
    }

    private function switchedOn(): bool
    {
        return filter_var($this->config->get('gef_approvals.four_eyes', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true;
    }
}
