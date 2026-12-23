<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** F01: one row per GEF sync run: who started it, why, and what it found. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_runs', function (Blueprint $table) {
            $table->id();
            $table->string('trigger', 16);
            $table->string('status', 16)->index();
            $table->foreignId('started_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            // Kenyan activities read from GEF's files, and those that could not be used.
            $table->integer('activities')->default(0);
            $table->integer('activities_skipped')->default(0);
            $table->integer('projects_created')->default(0);
            $table->integer('changes_applied')->default(0);
            $table->integer('changes_pending')->default(0);
            $table->integer('conflicts')->default(0);
            // Why activities were skipped, one line each.
            $table->jsonb('warnings')->default('[]');
            $table->text('error')->nullable();
            $table->timestamps();
        });

        DB::statement("alter table sync_runs add constraint sync_runs_trigger_valid check (trigger in ('console', 'schedule', 'manual', 'upload'))");
        DB::statement("alter table sync_runs add constraint sync_runs_status_valid check (status in ('running', 'succeeded', 'up_to_date', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_runs');
    }
};
