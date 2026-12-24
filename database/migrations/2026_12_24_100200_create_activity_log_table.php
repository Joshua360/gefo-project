<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The platform's audit log (F07, step 5), written by spatie/laravel-activitylog.
 * The columns are the package's own; `properties` also holds the IP address and
 * browser of each entry.
 *
 * Nobody can change or delete an entry, not even the app: a trigger refuses
 * UPDATE, DELETE and TRUNCATE. When the OFP sets a retention period, removing
 * old entries will need its own reviewed migration.
 *
 * `migrate:fresh` drops tables but not functions, so the function is created
 * with OR REPLACE. Rolling back refuses while the log holds entries, so a
 * rollback can't delete the audit trail.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->string('log_name')->nullable()->index();
            $table->text('description');
            $table->nullableMorphs('subject', 'subject');
            $table->string('event')->nullable()->index();
            $table->nullableMorphs('causer', 'causer');
            $table->jsonb('attribute_changes')->nullable();
            $table->jsonb('properties')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION gef_audit_log_reject_change() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'The audit log is append-only: % on % is not allowed', TG_OP, TG_TABLE_NAME
                    USING ERRCODE = '55000';
            END;
            $$;

            CREATE TRIGGER activity_log_append_only
                BEFORE UPDATE OR DELETE ON activity_log
                FOR EACH ROW EXECUTE FUNCTION gef_audit_log_reject_change();

            CREATE TRIGGER activity_log_no_truncate
                BEFORE TRUNCATE ON activity_log
                FOR EACH STATEMENT EXECUTE FUNCTION gef_audit_log_reject_change();
            SQL);
    }

    public function down(): void
    {
        if (Schema::hasTable('activity_log') && DB::table('activity_log')->exists()) {
            throw new RuntimeException('The audit log holds entries, and rolling back would delete them. Nothing was changed.');
        }

        Schema::dropIfExists('activity_log');
        DB::statement('DROP FUNCTION IF EXISTS gef_audit_log_reject_change()');
    }
};
