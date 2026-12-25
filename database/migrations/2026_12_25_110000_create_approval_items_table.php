<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F04, step 9a: Approvals. One row per thing sent for approval: its kind,
 * its project, where it is in the workflow, who sent it last and who
 * reviews or decided it. What was sent is in approval_revisions, and what
 * happened in approval_events.
 *
 * The database keeps the workflow too, not only the app (TOR M09-006):
 * - checks keep each status's columns consistent;
 * - one item at a time per thing to approve, until it is decided;
 * - a trigger refuses deleting an item, changing what it is about, changing
 *   a decided item, and every move between statuses the workflow doesn't
 *   allow.
 *
 * `migrate:fresh` drops tables but not functions, so the function is created
 * with OR REPLACE. Rolling back refuses while items exist, so it can't erase
 * decisions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_items', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 40);
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            // The thing within the project, such as a field; null for the project itself.
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('status', 16);
            $table->unsignedSmallInteger('revision_count');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('taken_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->boolean('self_approved')->default(false);
            $table->timestamps();

            $table->index(['status', 'submitted_at']);
            $table->index('project_id');
        });

        DB::statement("alter table approval_items add constraint approval_items_kind_valid check (kind ~ '^[a-z][a-z_]{0,39}$')");
        DB::statement("alter table approval_items add constraint approval_items_status_valid check (status in ('submitted', 'in_review', 'returned', 'approved', 'rejected', 'withdrawn'))");
        DB::statement('alter table approval_items add constraint approval_items_revision_count_valid check (revision_count >= 1)');
        // A reviewer while in review, and none while waiting; the reviewer and when they took it go together.
        DB::statement("alter table approval_items add constraint approval_items_reviewer_valid check ((reviewer_id is null) = (taken_at is null) and (status <> 'in_review' or reviewer_id is not null) and (status <> 'submitted' or reviewer_id is null))");
        // Approved, returned and rejected items say who decided and when: their reviewer.
        DB::statement("alter table approval_items add constraint approval_items_decision_valid check (case when status in ('approved', 'returned', 'rejected') then decided_by is not null and decided_at is not null and decided_by = reviewer_id else decided_by is null and decided_at is null end)");
        DB::statement("alter table approval_items add constraint approval_items_self_approved_valid check (not self_approved or status = 'approved')");
        DB::statement("create unique index approval_items_one_active on approval_items (kind, project_id, coalesce(subject_id, 0)) where status in ('submitted', 'in_review', 'returned')");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION gef_approval_items_guard() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP IN ('DELETE', 'TRUNCATE') THEN
                    RAISE EXCEPTION 'Approval items are kept: % on approval_items is not allowed', TG_OP USING ERRCODE = '55000';
                END IF;

                IF NEW.id <> OLD.id OR NEW.kind <> OLD.kind OR NEW.project_id <> OLD.project_id
                    OR NEW.subject_id IS DISTINCT FROM OLD.subject_id OR NEW.created_at IS DISTINCT FROM OLD.created_at THEN
                    RAISE EXCEPTION 'What approval item % is about can''t change', OLD.id USING ERRCODE = '55000';
                END IF;

                IF OLD.status IN ('approved', 'rejected', 'withdrawn') THEN
                    RAISE EXCEPTION 'Approval item % was decided (%), so it can''t change', OLD.id, OLD.status USING ERRCODE = '55000';
                END IF;

                IF NEW.revision_count < OLD.revision_count THEN
                    RAISE EXCEPTION 'Approval item % can''t lose revisions', OLD.id USING ERRCODE = '55000';
                END IF;

                IF NEW.status <> OLD.status AND NOT (OLD.status, NEW.status) IN (
                    ('submitted', 'in_review'), ('submitted', 'withdrawn'),
                    ('in_review', 'submitted'), ('in_review', 'approved'), ('in_review', 'returned'), ('in_review', 'rejected'),
                    ('returned', 'submitted'), ('returned', 'withdrawn')
                ) THEN
                    RAISE EXCEPTION 'Approval item % can''t move from % to %', OLD.id, OLD.status, NEW.status USING ERRCODE = '55000';
                END IF;

                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER approval_items_guard
                BEFORE UPDATE OR DELETE ON approval_items
                FOR EACH ROW EXECUTE FUNCTION gef_approval_items_guard();

            CREATE TRIGGER approval_items_no_truncate
                BEFORE TRUNCATE ON approval_items
                FOR EACH STATEMENT EXECUTE FUNCTION gef_approval_items_guard();
            SQL);
    }

    public function down(): void
    {
        if (Schema::hasTable('approval_items') && DB::table('approval_items')->exists()) {
            throw new RuntimeException('Approvals holds items, and rolling back would erase them and their decisions. Nothing was changed.');
        }

        Schema::dropIfExists('approval_items');
        DB::unprepared('DROP FUNCTION IF EXISTS gef_approval_items_guard()');
    }
};
