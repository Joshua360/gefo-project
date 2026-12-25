<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F04, step 9a: each item's history (TOR M09-002, M09-007): who sent, took,
 * approved, returned, rejected or withdrew it, when, with which revision and
 * the reason or note they gave. Returning and rejecting need a reason. Like
 * the revisions, the history is append-only (gef_approvals_append_only,
 * created with approval_revisions).
 *
 * Rolling back refuses while history exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_item_id')->constrained()->restrictOnDelete();
            $table->string('step', 16);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('revision');
            $table->text('text')->nullable();
            $table->timestamp('created_at');

            $table->index('approval_item_id');
        });

        DB::statement("alter table approval_events add constraint approval_events_step_valid check (step in ('submitted', 'taken', 'put_back', 'approved', 'returned', 'rejected', 'resubmitted', 'withdrawn'))");
        DB::statement('alter table approval_events add constraint approval_events_revision_valid check (revision >= 1)');
        DB::statement("alter table approval_events add constraint approval_events_text_valid check (text is null or (btrim(text) <> '' and char_length(text) <= 1000))");
        DB::statement("alter table approval_events add constraint approval_events_reason_given check (step not in ('returned', 'rejected') or text is not null)");

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER approval_events_append_only
                BEFORE UPDATE OR DELETE ON approval_events
                FOR EACH ROW EXECUTE FUNCTION gef_approvals_append_only();

            CREATE TRIGGER approval_events_no_truncate
                BEFORE TRUNCATE ON approval_events
                FOR EACH STATEMENT EXECUTE FUNCTION gef_approvals_append_only();
            SQL);
    }

    public function down(): void
    {
        if (Schema::hasTable('approval_events') && DB::table('approval_events')->exists()) {
            throw new RuntimeException('Approvals holds the history of its items, and rolling back would erase it. Nothing was changed.');
        }

        Schema::dropIfExists('approval_events');
    }
};
