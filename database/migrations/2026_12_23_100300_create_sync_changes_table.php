<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F01: every difference a sync finds between GEF's files and a project, and
 * whether it was applied or waits for review. Pending and conflicting changes
 * form the clerks' review queue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sync_run_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('kind', 32);
            $table->string('field', 64)->nullable();
            $table->jsonb('old_value')->nullable();
            $table->jsonb('new_value')->nullable();
            $table->string('status', 16);
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['status', 'project_id']);
            $table->index('project_id');
        });

        DB::statement("alter table sync_changes add constraint sync_changes_kind_valid check (kind in ('new_project', 'field_changed', 'unknown_agency', 'left_feed', 'returned_to_feed'))");
        DB::statement("alter table sync_changes add constraint sync_changes_status_valid check (status in ('applied', 'pending', 'conflict'))");
        DB::statement("alter table sync_changes add constraint sync_changes_field_for_field_changes check ((kind = 'field_changed') = (field is not null))");
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_changes');
    }
};
