<?php

namespace App\Modules\IdentityAdministration\Console;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\EmailAddress;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\IdentityAdministration\Invitations\StaffInvitations;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * Creates the first super admin on an environment and invites them (UJ9). Run
 * once; after that the super admin invites everyone else from the Users screen.
 * Running it again for someone who hasn't joined yet sends a new invitation.
 */
final class CreateSuperAdminCommand extends Command
{
    protected $signature = 'gef:create-super-admin
        {email : Their email address, which is also their sign-in name}
        {--name= : Their full name}
        {--show-link : Print the one-time invitation link instead of emailing it, for an environment without email}';

    protected $description = 'Create the first super admin and send them an invitation';

    public function handle(StaffInvitations $invitations): int
    {
        $email = EmailAddress::normalise($this->argument('email'));
        $name = trim((string) $this->option('name'));

        $validator = Validator::make(compact('email', 'name'), [
            'email' => ['required', 'email:rfc', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
        ], ['name.required' => 'Give their full name with --name="…".']);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        if (! RoleModel::query()->where('name', Role::SuperAdmin->value)->where('guard_name', 'web')->exists()) {
            $this->error('The roles are missing. Run `php artisan db:seed --class=ReferenceDataSeeder --force` first.');

            return self::FAILURE;
        }

        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($user?->hasJoined()) {
            $this->error("{$email} already has an account. Change its role on the Users screen instead; nothing was changed.");

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($user, $email, $name): User {
            $user ??= new User;
            $user->forceFill(['name' => $name, 'email' => $email, 'password' => null, 'deactivated_at' => null])->save();
            $user->syncRoles([Role::SuperAdmin->value]);

            return $user;
        });

        $link = $invitations->invite($user, ['role' => Role::SuperAdmin->value], (bool) $this->option('show-link'));
        $hours = $invitations->validForHours();

        if ($link === null) {
            $this->info("Invited {$email} as super admin. The emailed link works once, within {$hours} hours.");

            return self::SUCCESS;
        }

        $this->info("Created {$email} as super admin. Pass them this one-time link privately; it works once, within {$hours} hours:");
        $this->line($link);

        return self::SUCCESS;
    }
}
