<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F07, step 5: one invitation token per email, for the `invitations` password
 * broker (config/auth.php). Laravel stores the token hashed, replaces it when a
 * new invitation is sent, and deletes it once used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_invitation_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_invitation_tokens');
    }
};
