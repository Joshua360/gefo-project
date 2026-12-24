<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F07, step 5: what staff sign-in needs on the users table.
 *
 * - A password can be empty: an invited person has none until they accept
 *   the invitation, so nobody can sign in to an account nobody has claimed.
 * - The authenticator secret and recovery codes are stored encrypted with the
 *   app key (see App\Models\User); the recovery codes are also hashed.
 * - A deactivated account keeps its row and its history, and can't sign in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable()->change();
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
        });
    }

    public function down(): void
    {
        $invited = DB::table('users')->whereNull('password')->count();

        if ($invited > 0) {
            throw new RuntimeException("Invited users without a password yet: {$invited}. Remove them before rolling back. Nothing was changed.");
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['app_authentication_secret', 'app_authentication_recovery_codes', 'deactivated_at', 'last_login_at']);
            $table->string('password')->nullable(false)->change();
        });
    }
};
