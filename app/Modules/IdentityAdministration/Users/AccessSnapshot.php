<?php

namespace App\Modules\IdentityAdministration\Users;

use App\Models\User;

/**
 * Someone's role and project access in words, for the audit log: agencies by
 * code and projects by GEF ID, so an entry still reads correctly after the
 * records change.
 */
final class AccessSnapshot
{
    /** @return array{role: string|null, agencies: list<string>, projects: list<string>} */
    public static function of(User $user): array
    {
        $user->unsetRelation('roles')->unsetRelation('agencies')->unsetRelation('assignedProjects');

        return [
            'role' => $user->staffRole()?->value,
            'agencies' => $user->agencies()->orderBy('code')->pluck('code')->map(fn (mixed $code): string => (string) $code)->values()->all(),
            'projects' => $user->assignedProjects()->orderBy('gef_project_id')->pluck('gef_project_id')->map(fn (mixed $id): string => (string) $id)->values()->all(),
        ];
    }
}
