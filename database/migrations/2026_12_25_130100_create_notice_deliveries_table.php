<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F04, step 9d (TOR M09-003, M09-008): a record of every notice the portal
 * sends, one row per person: what it said, whether it reached their bell,
 * and what happened to its email, with each failed attempt's error. Approvers
 * and the super admin read it on the Notices screen.
 *
 * The database keeps the record too: rows are never deleted, and what a
 * notice said, to whom and when never changes. Only the delivery columns
 * change, as the email is sent or fails. One digest per person per day.
 *
 * `migrate:fresh` drops tables but not functions, so the function is created
 * with OR REPLACE. Rolling back refuses while the record holds anything.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notice_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('notice', 32);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('approval_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('subject', 300);
            $table->text('body');
            // A path in the admin panel, such as /admin/approvals/12; emails add the site's address.
            $table->string('url', 500)->nullable();
            // null: the notice has no in-app copy, or no email.
            $table->string('in_app_status', 16)->nullable();
            $table->string('email_status', 16)->nullable();
            $table->unsignedSmallInteger('email_attempts')->default(0);
            $table->text('email_error')->nullable();
            $table->timestamp('emailed_at')->nullable();
            // The working day a digest is for, in Nairobi time.
            $table->date('digest_on')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });

        DB::statement("alter table notice_deliveries add constraint notice_deliveries_notice_valid check (notice in ('approval_submitted', 'approval_resubmitted', 'approval_approved', 'approval_returned', 'approval_rejected', 'approvals_digest', 'test'))");
        DB::statement("alter table notice_deliveries add constraint notice_deliveries_in_app_valid check (in_app_status in ('sent', 'failed'))");
        DB::statement("alter table notice_deliveries add constraint notice_deliveries_email_valid check (email_status in ('waiting', 'sent', 'failed', 'not_sent'))");
        DB::statement('alter table notice_deliveries add constraint notice_deliveries_some_channel check (in_app_status is not null or email_status is not null)');
        DB::statement('alter table notice_deliveries add constraint notice_deliveries_subject_present check (length(btrim(subject)) > 0)');
        DB::statement("alter table notice_deliveries add constraint notice_deliveries_emailed_valid check ((emailed_at is not null) = (email_status is not distinct from 'sent'))");
        DB::statement("alter table notice_deliveries add constraint notice_deliveries_digest_valid check ((digest_on is not null) = (notice = 'approvals_digest'))");
        DB::statement('create unique index notice_deliveries_one_digest_a_day on notice_deliveries (user_id, digest_on) where digest_on is not null');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION gef_notice_deliveries_guard() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP IN ('DELETE', 'TRUNCATE') THEN
                    RAISE EXCEPTION 'The record of notices sent is kept: % on notice_deliveries is not allowed', TG_OP USING ERRCODE = '55000';
                END IF;

                IF (to_jsonb(NEW) - ARRAY['in_app_status', 'email_status', 'email_attempts', 'email_error', 'emailed_at', 'updated_at'])
                    <> (to_jsonb(OLD) - ARRAY['in_app_status', 'email_status', 'email_attempts', 'email_error', 'emailed_at', 'updated_at']) THEN
                    RAISE EXCEPTION 'What notice % said, to whom and when, can''t change', OLD.id USING ERRCODE = '55000';
                END IF;

                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER notice_deliveries_guard
                BEFORE UPDATE OR DELETE ON notice_deliveries
                FOR EACH ROW EXECUTE FUNCTION gef_notice_deliveries_guard();

            CREATE TRIGGER notice_deliveries_no_truncate
                BEFORE TRUNCATE ON notice_deliveries
                FOR EACH STATEMENT EXECUTE FUNCTION gef_notice_deliveries_guard();
            SQL);
    }

    public function down(): void
    {
        if (Schema::hasTable('notice_deliveries') && DB::table('notice_deliveries')->exists()) {
            throw new RuntimeException('The portal has sent notices, and rolling back would erase the record of them. Nothing was changed.');
        }

        Schema::dropIfExists('notice_deliveries');
        DB::unprepared('DROP FUNCTION IF EXISTS gef_notice_deliveries_guard()');
    }
};
