<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F05, step 10d: requests for an update. An approver asks the agency staff
 * who reach a flagged project for an update by a due date; one of them marks
 * it done, saying what they updated.
 *
 * The database keeps every request as it was sent: none is deleted, what it
 * asked and by when never change, and once marked done it never changes
 * again. A project has at most one open request at a time.
 *
 * `migrate:fresh` drops tables but not functions, so the function is created
 * with OR REPLACE. Rolling back refuses while there are requests.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('update_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            // What the approver asks for, as plain text.
            $table->text('message');
            $table->date('due_on');
            $table->foreignId('answered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('answered_at')->nullable();
            // What the agency staff updated, as plain text.
            $table->text('answer')->nullable();
            $table->timestamps();

            $table->index('project_id');
            $table->index('answered_at');
        });

        DB::statement('alter table update_requests add constraint update_requests_message_present check (length(btrim(message)) > 0 and length(message) <= 2000)');
        DB::statement('alter table update_requests add constraint update_requests_answered_together check ((answered_at is null) = (answered_by is null) and (answered_at is null) = (answer is null))');
        DB::statement('alter table update_requests add constraint update_requests_answer_present check (answer is null or (length(btrim(answer)) > 0 and length(answer) <= 2000))');
        DB::statement('alter table update_requests add constraint update_requests_answered_after_sent check (answered_at is null or answered_at >= created_at)');
        DB::statement('create unique index update_requests_one_open on update_requests (project_id) where answered_at is null');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION gef_update_requests_guard() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP IN ('DELETE', 'TRUNCATE') THEN
                    RAISE EXCEPTION 'Requests for an update are kept: % on update_requests is not allowed', TG_OP USING ERRCODE = '55000';
                END IF;
                IF OLD.answered_at IS NOT NULL THEN
                    RAISE EXCEPTION 'Request % was marked done, so it can''t change', OLD.id USING ERRCODE = '55000';
                END IF;
                IF NEW.project_id <> OLD.project_id OR NEW.requested_by <> OLD.requested_by OR NEW.message <> OLD.message
                    OR NEW.due_on <> OLD.due_on OR NEW.created_at IS DISTINCT FROM OLD.created_at THEN
                    RAISE EXCEPTION 'Request % keeps what it asked, of whom and by when', OLD.id USING ERRCODE = '55000';
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER update_requests_guard
                BEFORE UPDATE OR DELETE ON update_requests
                FOR EACH ROW EXECUTE FUNCTION gef_update_requests_guard();

            CREATE TRIGGER update_requests_no_truncate
                BEFORE TRUNCATE ON update_requests
                FOR EACH STATEMENT EXECUTE FUNCTION gef_update_requests_guard();
            SQL);
    }

    public function down(): void
    {
        if (Schema::hasTable('update_requests') && DB::table('update_requests')->exists()) {
            throw new RuntimeException('Approvers have asked for updates, and rolling back would erase the record. Nothing was changed.');
        }

        Schema::dropIfExists('update_requests');
        DB::unprepared('DROP FUNCTION IF EXISTS gef_update_requests_guard()');
    }
};
