<?php

namespace App\Modules\IdentityAdministration\Filament\Resources\Users;

use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Str;

/**
 * The role and project access fields, shared by "Invite someone" and "Change
 * role or access". Agencies and projects show only for agency staff (UJ4).
 */
final class StaffAccessFields
{
    /** @return list<Select> */
    public static function make(): array
    {
        $forAgencyStaff = fn (Get $get): bool => $get('role') === Role::AgencyStaff->value;

        return [
            Select::make('role')
                ->label('Role')
                ->options(self::roles())
                ->required()
                ->live()
                ->helperText('One role per person. Agency staff also need the agencies or projects they work on.'),

            Select::make('agencies')
                ->label('Every project of these agencies')
                ->multiple()
                ->searchable()
                ->options(fn (): array => self::agencies())
                ->visible($forAgencyStaff)
                ->requiredWithout('projects')
                ->helperText('The projects each agency implements, including ones added later.'),

            Select::make('projects')
                ->label('These projects')
                ->multiple()
                ->searchable()
                ->options(fn (): array => self::projects())
                ->visible($forAgencyStaff)
                ->requiredWithout('agencies'),
        ];
    }

    /** @return array<string, string> */
    private static function roles(): array
    {
        $roles = [];

        foreach (Role::cases() as $role) {
            $roles[$role->value] = $role->label();
        }

        return $roles;
    }

    /** @return array<int, string> */
    private static function agencies(): array
    {
        return Agency::query()
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Agency $agency): array => [$agency->id => "{$agency->code} · {$agency->name}"])
            ->all();
    }

    /** @return array<int, string> */
    private static function projects(): array
    {
        return Project::query()
            ->orderBy('gef_project_id')
            ->get(['id', 'gef_project_id', 'gef_title'])
            ->mapWithKeys(fn (Project $project): array => [
                $project->id => 'GEF '.$project->gef_project_id.' · '.Str::limit((string) $project->gef_title, 80),
            ])
            ->all();
    }
}
