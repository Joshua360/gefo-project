<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 9d, agreed with Joshua (J2): Laravel's standard notifications table,
 * which the admin panel's notification bell reads. Each person sees only
 * their own notices, on every screen of the panel, his CMS screens too.
 * A notice is a convenience copy: notice_deliveries keeps the record of
 * what was sent to whom.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            // jsonb, not the stub's text: the bell asks PostgreSQL for data->>'format'.
            $table->jsonb('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
