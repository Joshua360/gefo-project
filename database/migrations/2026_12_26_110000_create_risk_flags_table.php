<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F05, step 10c: the risk flags on projects, with when each was raised and
 * cleared, and why. The portal raises and clears them; nobody dismisses
 * one (S9).
 *
 * The database keeps the history: a flag is never deleted, its project,
 * rule and when it was raised never change, and once cleared it never
 * changes again. One flag per project and rule is open at a time.
 *
 * `migrate:fresh` drops tables but not functions, so the function is created
 * with OR REPLACE. Rolling back refuses while there are flags.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_flags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            // A RiskRule key, such as low_disbursement.
            $table->string('rule', 40);
            // Why it is raised, as the latest check found it.
            $table->text('reason');
            $table->timestamp('raised_at');
            // When a check last found the risk still there.
            $table->timestamp('checked_at');
            $table->timestamp('cleared_at')->nullable();
            $table->text('cleared_note')->nullable();
            $table->timestamps();

            $table->index('project_id');
            $table->index('raised_at');
            $table->index('cleared_at');
        });

        DB::statement("alter table risk_flags add constraint risk_flags_rule_valid check (rule ~ '^[a-z][a-z_]{1,39}$')");
        DB::statement('alter table risk_flags add constraint risk_flags_reason_present check (length(btrim(reason)) > 0)');
        DB::statement('alter table risk_flags add constraint risk_flags_checked_after_raised check (checked_at >= raised_at)');
        DB::statement('alter table risk_flags add constraint risk_flags_cleared_after_raised check (cleared_at is null or cleared_at >= raised_at)');
        DB::statement('alter table risk_flags add constraint risk_flags_cleared_says_why check ((cleared_at is null) = (cleared_note is null) and (cleared_note is null or length(btrim(cleared_note)) > 0))');
        DB::statement('create unique index risk_flags_one_open on risk_flags (project_id, rule) where cleared_at is null');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION gef_risk_flags_guard() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP IN ('DELETE', 'TRUNCATE') THEN
                    RAISE EXCEPTION 'Risk flags are kept: % on risk_flags is not allowed', TG_OP USING ERRCODE = '55000';
                END IF;
                IF OLD.cleared_at IS NOT NULL THEN
                    RAISE EXCEPTION 'Risk flag % was cleared, so it can''t change', OLD.id USING ERRCODE = '55000';
                END IF;
                IF NEW.project_id <> OLD.project_id OR NEW.rule <> OLD.rule OR NEW.raised_at <> OLD.raised_at OR NEW.created_at IS DISTINCT FROM OLD.created_at THEN
                    RAISE EXCEPTION 'Risk flag % keeps its project, rule and when it was raised', OLD.id USING ERRCODE = '55000';
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER risk_flags_guard
                BEFORE UPDATE OR DELETE ON risk_flags
                FOR EACH ROW EXECUTE FUNCTION gef_risk_flags_guard();

            CREATE TRIGGER risk_flags_no_truncate
                BEFORE TRUNCATE ON risk_flags
                FOR EACH STATEMENT EXECUTE FUNCTION gef_risk_flags_guard();
            SQL);
    }

    public function down(): void
    {
        if (Schema::hasTable('risk_flags') && DB::table('risk_flags')->exists()) {
            throw new RuntimeException('The portal has raised risk flags, and rolling back would erase their history. Nothing was changed.');
        }

        Schema::dropIfExists('risk_flags');
        DB::unprepared('DROP FUNCTION IF EXISTS gef_risk_flags_guard()');
    }
};
