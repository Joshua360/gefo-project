<?php

namespace App\Shared\DemoAuth\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

final class CreateDemoUser extends Command
{
    protected $signature = 'gef:demo-user';
    protected $description = 'Create a local GEF demonstration user in the shared users table';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('This command is only available for local development.');
            return self::FAILURE;
        }

        // Refuse to write to any database other than the local GEF development DB.
        $connection = DB::connection();
        // The Compose service `db` is acceptable ONLY for an explicitly enabled
        // local Docker development environment; remote DB hosts stay blocked.
        $allowedHosts = ['127.0.0.1', 'localhost', '::1'];
        if (config('gef_demo_auth.local_docker', false) === true) {
            $allowedHosts[] = 'db';
        }

        if ($connection->getDriverName() !== 'pgsql'
            || ! in_array($connection->getConfig('host'), $allowedHosts, true)
            || $connection->selectOne('SELECT current_database() AS name')->name !== 'gef_platform') {
            $this->error('Expected the local PostgreSQL gef_platform database. Check .env.');
            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Full name'));
        $email = strtolower(trim((string) $this->ask('Email address')));
        $password = $this->secret('Password (at least 12 characters)');
        $confirmation = $this->secret('Confirm password');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }
            return self::FAILURE;
        }

        if (strlen($password) > 72) {
            $this->error('Use a password of 72 bytes or fewer for bcrypt compatibility.');
            return self::FAILURE;
        }

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $this->error('An account with this email already exists. Nothing was changed.');
            return self::FAILURE;
        }

        $user = new User();
        $user->name = $name;
        $user->email = $email;
        $user->password = Hash::make($password);
        $user->save();

        $this->info('Created user: '.$user->email);
        $this->line('To grant temporary CMS preview access, add the email to GEF_DEMO_CMS_ADMINS in .env.');
        return self::SUCCESS;
    }
}
