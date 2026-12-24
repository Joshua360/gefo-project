<?php

namespace App\Modules\IdentityAdministration\Filament\Resources\Users;

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\IdentityAdministration\Filament\Resources\Users\Pages\ListUsers;
use App\Modules\IdentityAdministration\Users\StaffStatus;
use Filament\Actions\ActionGroup;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Users screen (step 5b, UJ9): the super admin invites staff, changes
 * their role or access, resets two-factor, and deactivates or reactivates
 * accounts. Accounts are never deleted. See UserPolicy and UserActions.
 */
final class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'users';

    protected static ?string $modelLabel = 'user';

    protected static ?string $navigationLabel = 'Users';

    protected static string|\UnitEnum|null $navigationGroup = 'Users and access';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'name';

    /** @return Builder<User> */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<User> $users */
        $users = parent::getEloquentQuery();

        return $users->with(['roles', 'agencies:id,code'])->withCount('assignedProjects');
    }

    public static function table(Table $table): Table
    {
        $timezone = config('gef_staff.display_timezone');

        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Name')
                    ->description(fn (User $record): string => $record->email)
                    ->searchable(['name', 'email'])
                    ->sortable(),
                TextColumn::make('role')
                    ->label('Role')
                    ->state(fn (User $record): ?string => $record->staffRole()?->label())
                    ->placeholder('No role'),
                TextColumn::make('projectAccess')
                    ->label('Projects')
                    ->state(fn (User $record): string => self::projectAccess($record))
                    ->wrap(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (User $record): string => StaffStatus::of($record)->label())
                    ->color(fn (User $record): string => StaffStatus::of($record)->color()),
                IconColumn::make('twoFactor')
                    ->label('Two-factor')
                    ->boolean()
                    ->state(fn (User $record): bool => $record->hasTwoFactor()),
                TextColumn::make('last_login_at')
                    ->label('Last sign-in')
                    ->since(is_string($timezone) ? $timezone : null)
                    ->dateTimeTooltip('j M Y, H:i', is_string($timezone) ? $timezone : null)
                    ->placeholder('Never')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Role')
                    ->options(array_column(array_map(fn (Role $role): array => [$role->value, $role->label()], Role::cases()), 1, 0))
                    ->query(function (Builder $query, array $data): Builder {
                        $role = Role::tryFrom(is_string($data['value'] ?? null) ? $data['value'] : '');

                        return $role === null ? $query : $query->whereHas('roles', fn (Builder $roles): Builder => $roles->where('name', $role->value));
                    }),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(StaffStatus::options())
                    ->query(function (Builder $query, array $data): Builder {
                        StaffStatus::tryFrom(is_string($data['value'] ?? null) ? $data['value'] : '')?->constrain($query);

                        return $query;
                    }),
            ])
            ->recordActions([
                ActionGroup::make([
                    UserActions::changeAccess(),
                    UserActions::resendInvitation(),
                    UserActions::resetTwoFactor(),
                    UserActions::deactivate(),
                    UserActions::reactivate(),
                ]),
            ])
            ->toolbarActions([])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return ['index' => ListUsers::route('/')];
    }

    /** Which projects someone reaches, in a few words. */
    private static function projectAccess(User $user): string
    {
        $role = $user->staffRole();

        if ($role === null || ! in_array(Permission::ProjectsViewInternal, $role->permissions(), true)) {
            return 'None';
        }

        if (in_array(Permission::ProjectsAccessAll, $role->permissions(), true)) {
            return 'All projects';
        }

        $parts = [];
        $agencies = $user->agencies->pluck('code')->implode(', ');

        if ($agencies !== '') {
            $parts[] = "All of {$agencies}";
        }

        $count = (int) $user->getAttribute('assigned_projects_count');

        if ($count > 0) {
            $parts[] = $count === 1 ? '1 project' : "{$count} projects";
        }

        return $parts === [] ? 'None' : implode(' + ', $parts);
    }
}
