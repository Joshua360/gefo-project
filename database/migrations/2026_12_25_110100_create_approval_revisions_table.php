<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F04, step 9a: each time an item is sent, a fixed copy of what the public
 * would see (TOR M09-006). Approving publishes from the latest copy, so what
 * was approved is exactly what was reviewed. A trigger refuses UPDATE,
 * DELETE and TRUNCATE, so nobody can change a copy afterwards.
 *
 * Rolling back refuses while copies exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_item_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->jsonb('snapshot');
            $table->text('note')->nullable();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->unique(['approval_item_id', 'number']);
        });

        DB::statement('alter table approval_revisions add constraint approval_revisions_number_valid check (number >= 1)');
        DB::statement("alter table approval_revisions add constraint approval_revisions_snapshot_valid check (jsonb_typeof(snapshot) = 'object')");
        DB::statement("alter table approval_revisions add constraint approval_revisions_note_valid check (note is null or (btrim(note) <> '' and char_length(note) <= 1000))");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION gef_approvals_append_only() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'Approvals keeps its history: % on % is not allowed', TG_OP, TG_TABLE_NAME
                    USING ERRCODE = '55000';
            END;
            $$;

            CREATE TRIGGER approval_revisions_append_only
                BEFORE UPDATE OR DELETE ON approval_revisions
                FOR EACH ROW EXECUTE FUNCTION gef_approvals_append_only();

            CREATE TRIGGER approval_revisions_no_truncate
                BEFORE TRUNCATE ON approval_revisions
                FOR EACH STATEMENT EXECUTE FUNCTION gef_approvals_append_only();
            SQL);
    }

    public function down(): void
    {
        if (Schema::hasTable('approval_revisions') && DB::table('approval_revisions')->exists()) {
            throw new RuntimeException('Approvals holds what was sent for approval, and rolling back would erase it. Nothing was changed.');
        }

        Schema::dropIfExists('approval_revisions');
        // approval_events, rolled back first, used the same function.
        DB::unprepared('DROP FUNCTION IF EXISTS gef_approvals_append_only()');
    }
};
