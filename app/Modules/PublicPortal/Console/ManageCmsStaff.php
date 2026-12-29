<?php

namespace App\Modules\PublicPortal\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Provision existing Railway users through a privileged server console only. */
final class ManageCmsStaff extends Command
{
    protected $signature = 'gef:cms-staff {email : Existing user email} {role? : editor or publisher}
        {--revoke : Remove CMS permission} {--database= : Expected PostgreSQL database name}
        {--confirm : Explicitly authorize the operation}';
    protected $description = 'Grant or revoke an existing user CMS editor/publisher access (server console only)';

    public function handle(): int
    {
        if (! $this->option('confirm') || ! is_string($this->option('database')) || $this->option('database') === '') {
            $this->error('Specify --database=EXPECTED_DB and --confirm. No changes made.');
            return self::FAILURE;
        }
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->error('PostgreSQL is required.');
            return self::FAILURE;
        }
        $actual = (string) DB::selectOne('SELECT current_database() AS name')->name;
        if (! hash_equals((string) $this->option('database'), $actual)) {
            $this->error('Wrong database. Connected to '.$actual.'; no changes made.');
            return self::FAILURE;
        }
        if (!Schema::hasTable('cms_staff_access') || !Schema::hasTable('cms_staff_access_events')) {
            $this->error('The CMS staff access migration has not run.');
            return self::FAILURE;
        }
        $email = strtolower(trim((string) $this->argument('email')));
        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();
        if (!$user) {
            $this->error('User not found. Create a normal account first; this command never creates accounts.');
            return self::FAILURE;
        }
        $revoke = (bool) $this->option('revoke');
        $role = $this->argument('role');
        if (!$revoke && !in_array($role, ['editor', 'publisher'], true)) {
            $this->error('Role must be editor or publisher.');
            return self::FAILURE;
        }
        DB::transaction(function () use ($user, $revoke, $role): void {
            $row = DB::table('cms_staff_access')->where('user_id', $user->getKey())->lockForUpdate()->first();
            $previous = $row?->role;
            if ($revoke) {
                if ($row) DB::table('cms_staff_access')->where('user_id', $user->getKey())->delete();
                $action = 'revoked';
                $new = null;
            } else {
                $new = (string) $role;
                if ($row) {
                    DB::table('cms_staff_access')->where('user_id', $user->getKey())->update(['role'=>$new,'updated_at'=>now()]);
                } else {
                    DB::table('cms_staff_access')->insert(['user_id'=>$user->getKey(),'role'=>$new,'created_at'=>now(),'updated_at'=>now()]);
                }
                $action = $row ? 'changed' : 'assigned';
            }
            if ($previous !== $new) {
                DB::table('cms_staff_access_events')->insert([
                    'user_id'=>$user->getKey(), 'action'=>$action, 'previous_role'=>$previous,
                    'new_role'=>$new, 'created_at'=>now(),
                ]);
            }
        });
        $this->info($revoke ? 'CMS access revoked.' : 'CMS role assigned: '.$role);
        return self::SUCCESS;
    }
}
