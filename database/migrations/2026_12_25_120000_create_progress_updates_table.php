<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F02, step 9c: the progress updates the public sees. A row is written only
 * when an approver approves an update in Approvals, from what was sent, so
 * it holds exactly what was approved: the period, an optional status, the
 * summary, and the milestones reached as plain text, so later edits to the
 * milestones don't change it. The project page shows the one with the
 * latest period (PublicProjectProgress).
 *
 * The database keeps the record too, not only the app: nothing is deleted,
 * and what an update says never changes. An approver can take one off the
 * public site, with a reason, once; to say something else, staff send a new
 * update.
 *
 * `migrate:fresh` drops tables but not functions, so the function is created
 * with OR REPLACE. Rolling back refuses while updates exist, so it can't
 * erase what was published.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('progress_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            // The Approvals item it was approved in: one update per item.
            $table->foreignId('approval_item_id')->unique()->constrained()->restrictOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 16)->nullable();
            $table->text('summary');
            // The milestones reached, by name, as they were when it was sent.
            $table->jsonb('milestones');
            // Who sent the version that was approved.
            $table->foreignId('written_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at');
            $table->timestamp('taken_off_at')->nullable();
            $table->foreignId('taken_off_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('taken_off_reason')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'period_end']);
        });

        DB::statement("alter table progress_updates add constraint progress_updates_status_valid check (status in ('on_track', 'some_delays', 'off_track'))");
        DB::statement('alter table progress_updates add constraint progress_updates_period_valid check (period_start <= period_end)');
        DB::statement('alter table progress_updates add constraint progress_updates_summary_present check (length(btrim(summary)) > 0)');
        DB::statement("alter table progress_updates add constraint progress_updates_milestones_list check (jsonb_typeof(milestones) = 'array')");
        // Taken off with who did it and why, all together, or not at all.
        DB::statement('alter table progress_updates add constraint progress_updates_taken_off_valid check ((taken_off_at is null) = (taken_off_by is null) and (taken_off_at is null) = (taken_off_reason is null) and (taken_off_reason is null or length(btrim(taken_off_reason)) > 0))');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION gef_progress_updates_guard() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP IN ('DELETE', 'TRUNCATE') THEN
                    RAISE EXCEPTION 'Published progress updates are kept: % on progress_updates is not allowed', TG_OP USING ERRCODE = '55000';
                END IF;

                IF OLD.taken_off_at IS NOT NULL THEN
                    RAISE EXCEPTION 'Progress update % was taken off the public site, so it can''t change', OLD.id USING ERRCODE = '55000';
                END IF;

                IF (to_jsonb(NEW) - ARRAY['taken_off_at', 'taken_off_by', 'taken_off_reason', 'updated_at'])
                    <> (to_jsonb(OLD) - ARRAY['taken_off_at', 'taken_off_by', 'taken_off_reason', 'updated_at']) THEN
                    RAISE EXCEPTION 'What progress update % says can''t change: send a new one', OLD.id USING ERRCODE = '55000';
                END IF;

                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER progress_updates_guard
                BEFORE UPDATE OR DELETE ON progress_updates
                FOR EACH ROW EXECUTE FUNCTION gef_progress_updates_guard();

            CREATE TRIGGER progress_updates_no_truncate
                BEFORE TRUNCATE ON progress_updates
                FOR EACH STATEMENT EXECUTE FUNCTION gef_progress_updates_guard();
            SQL);
    }

    public function down(): void
    {
        if (Schema::hasTable('progress_updates') && DB::table('progress_updates')->exists()) {
            throw new RuntimeException('Projects have published progress updates, and rolling back would erase them. Nothing was changed.');
        }

        Schema::dropIfExists('progress_updates');
        DB::unprepared('DROP FUNCTION IF EXISTS gef_progress_updates_guard()');
    }
};
