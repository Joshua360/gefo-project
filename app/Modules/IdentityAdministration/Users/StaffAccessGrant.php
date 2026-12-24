<?php

namespace App\Modules\IdentityAdministration\Users;

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;

/**
 * What a person may reach: one role (step 5) and, for agency staff only, the
 * agencies and projects they work on (UJ4). Other roles reach projects through
 * their permissions, so they carry neither.
 */
final readonly class StaffAccessGrant
{
    /**
     * @param  list<int>  $agencyIds
     * @param  list<int>  $projectIds
     */
    private function __construct(
        public Role $role,
        public array $agencyIds,
        public array $projectIds,
    ) {}

    /**
     * Builds the grant from a form's values, refusing what doesn't exist.
     *
     * @param  iterable<mixed>  $agencyIds
     * @param  iterable<mixed>  $projectIds
     *
     * @throws StaffManagementRefused
     */
    public static function from(mixed $role, iterable $agencyIds = [], iterable $projectIds = []): self
    {
        $role = $role instanceof Role ? $role : Role::tryFrom(is_string($role) ? $role : '');

        if ($role === null) {
            throw new StaffManagementRefused('Choose a role.');
        }

        if ($role !== Role::AgencyStaff) {
            return new self($role, [], []);
        }

        $agencies = self::ids($agencyIds);
        $projects = self::ids($projectIds);

        if ($agencies === [] && $projects === []) {
            throw new StaffManagementRefused('Choose at least one agency or project for agency staff.');
        }

        if (Agency::query()->whereKey($agencies)->count() !== count($agencies)
            || Project::query()->whereKey($projects)->count() !== count($projects)) {
            throw new StaffManagementRefused('One of the agencies or projects no longer exists. Reload the page and try again.');
        }

        return new self($role, $agencies, $projects);
    }

    /** Gives the person exactly this role and access, replacing what they had. */
    public function applyTo(User $user): void
    {
        $user->syncRoles([$this->role->value]);
        $user->agencies()->sync($this->agencyIds);
        $user->assignedProjects()->sync($this->projectIds);
    }

    /**
     * @param  iterable<mixed>  $values
     * @return list<int>
     */
    private static function ids(iterable $values): array
    {
        $ids = [];

        foreach ($values as $value) {
            if (is_int($value) || (is_string($value) && ctype_digit($value))) {
                $ids[(int) $value] = (int) $value;
            }
        }

        ksort($ids);

        return array_values($ids);
    }
}
