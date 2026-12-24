<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F07, step 5b.
 *
 * - sessions_revoked_at: sessions that began before this time end at their
 *   next request. Set when the super admin resets someone's two-factor.
 * - invitation_requested_at: the invitee asked for a new invitation after
 *   theirs expired; cleared when a new one is sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('sessions_revoked_at')->nullable();
            $table->timestamp('invitation_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['sessions_revoked_at', 'invitation_requested_at']);
        });
    }
};
