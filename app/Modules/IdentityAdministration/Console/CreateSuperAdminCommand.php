<?php

namespace App\Modules\IdentityAdministration\Console;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\EmailAddress;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\IdentityAdministration\Invitations\InvitationNotSent;
use App\Modules\IdentityAdministration\Invitations\StaffInvitations;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * Creates the first super admin on an environment and emails them an
 * invitation (UJ9). Run once; after that the super admin invites everyone else
 * from the Users screen. Running it again for someone who hasn't joined yet
 * sends a new invitation. If the email can't be sent, nothing is changed;
 * --show-link prints the link instead, for when email isn't working.
 */
final class CreateSuperAdminCommand extends Command
{
    protected $signature = 'gef:create-super-admin
        {email : Their email address, which is also their sign-in name}
        {--name= : Their full name}
        {--show-link : Print the one-time invitation link instead of emailing it, only for when email is not working}';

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

        $showLink = (bool) $this->option('show-link');

        try {
            $link = DB::transaction(function () use ($user, $email, $name, $showLink, $invitations): ?string {
                $user ??= new User;
                $user->forceFill(['name' => $name, 'email' => $email, 'password' => null, 'deactivated_at' => null])->save();
                $user->syncRoles([Role::SuperAdmin->value]);

                if ($showLink) {
                    return $invitations->linkForOperator($user, ['role' => Role::SuperAdmin->value]);
                }

                $invitations->invite($user, ['role' => Role::SuperAdmin->value]);

                return null;
            });
        } catch (InvitationNotSent $notSent) {
            $this->error($notSent->emailIsSetUp
                ? 'The mail server didn’t take the invitation email; its error is in the log. Check the MAIL_ settings and run this again, or add --show-link to print the link instead. Nothing was changed.'
                : 'This server can’t send email yet. Set the MAIL_ variables first (see README.DOCKER.md), or add --show-link to print the link instead. Nothing was changed.');

            return self::FAILURE;
        }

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
