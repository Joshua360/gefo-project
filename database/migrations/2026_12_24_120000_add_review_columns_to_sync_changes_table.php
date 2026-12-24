<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F01, step 6b: the review queue. A pending or conflicting change stays open
 * until staff decide it, or until a later sync replaces it ("superseded").
 * The decision, who made it, when and why are kept on the change, and the
 * audit log records the same.
 *
 * At most one change per project and field is open at a time, so a decision
 * always answers GEF's latest value. Rolling back refuses once anything has
 * been decided, so it can't erase decisions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_changes', function (Blueprint $table) {
            $table->string('resolution', 32)->nullable();
            // Null when the sync closed the change itself.
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution_reason')->nullable();
        });

        DB::statement('alter table sync_changes drop constraint sync_changes_status_valid');
        DB::statement("alter table sync_changes add constraint sync_changes_status_valid check (status in ('applied', 'pending', 'conflict', 'resolved'))");

        // Before this step a field could have several open changes, when GEF
        // changed it again before anyone decided. Only the latest still says
        // what GEF publishes, so the older ones are closed as replaced.
        DB::statement(<<<'SQL'
            update sync_changes
            set status = 'resolved', resolution = 'superseded', resolved_at = now(),
                resolution_reason = 'GEF changed this field again before anyone decided.'
            where kind = 'field_changed' and status in ('pending', 'conflict')
              and id not in (
                select max(id) from sync_changes
                where kind = 'field_changed' and status in ('pending', 'conflict')
                group by project_id, field
              )
            SQL);

        DB::statement("alter table sync_changes add constraint sync_changes_resolution_valid check (resolution in ('accepted_gef', 'kept_ours', 'confirmed', 'agency_linked', 'agency_added', 'acknowledged', 'superseded'))");
        DB::statement("alter table sync_changes add constraint sync_changes_resolved_has_decision check ((status = 'resolved') = (resolution is not null) and (status = 'resolved') = (resolved_at is not null))");
        DB::statement("alter table sync_changes add constraint sync_changes_open_has_no_decider check (status = 'resolved' or (resolved_by is null and resolution_reason is null))");
        // Only the sync closes a change without a person and a reason.
        DB::statement("alter table sync_changes add constraint sync_changes_decided_by_someone check (resolution is null or resolution = 'superseded' or (resolved_by is not null and resolution_reason is not null))");

        DB::statement("create unique index sync_changes_one_open_per_field on sync_changes (project_id, field) where kind = 'field_changed' and status in ('pending', 'conflict')");
        DB::statement("create unique index sync_changes_one_open_per_project on sync_changes (project_id, kind) where kind in ('new_project', 'left_feed') and status in ('pending', 'conflict')");
    }

    public function down(): void
    {
        if (DB::table('sync_changes')->where('status', 'resolved')->exists()) {
            throw new RuntimeException('The review queue holds decisions, and rolling back would erase them. Nothing was changed.');
        }

        DB::statement('drop index sync_changes_one_open_per_project');
        DB::statement('drop index sync_changes_one_open_per_field');
        DB::statement('alter table sync_changes drop constraint sync_changes_decided_by_someone');
        DB::statement('alter table sync_changes drop constraint sync_changes_open_has_no_decider');
        DB::statement('alter table sync_changes drop constraint sync_changes_resolved_has_decision');
        DB::statement('alter table sync_changes drop constraint sync_changes_resolution_valid');
        DB::statement('alter table sync_changes drop constraint sync_changes_status_valid');
        DB::statement("alter table sync_changes add constraint sync_changes_status_valid check (status in ('applied', 'pending', 'conflict'))");

        Schema::table('sync_changes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resolved_by');
            $table->dropColumn(['resolution', 'resolved_at', 'resolution_reason']);
        });
    }
};
