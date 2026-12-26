<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F05, step 10d: the notices about requests for an update, to the agency
 * staff asked and back to the approver who asked, are recorded under
 * Notices sent like every other notice.
 *
 * Rolling back refuses once one has been sent, as the record of it would no
 * longer fit the table's rules.
 */
return new class extends Migration
{
    private const string NOTICES_BEFORE = "'approval_submitted', 'approval_resubmitted', 'approval_approved', 'approval_returned', 'approval_rejected', 'approvals_digest', 'test', 'risk_digest'";

    public function up(): void
    {
        DB::statement('alter table notice_deliveries drop constraint notice_deliveries_notice_valid');
        DB::statement('alter table notice_deliveries add constraint notice_deliveries_notice_valid check (notice in ('.self::NOTICES_BEFORE.", 'update_requested', 'update_request_done'))");
    }

    public function down(): void
    {
        if (Schema::hasTable('notice_deliveries') && DB::table('notice_deliveries')->whereIn('notice', ['update_requested', 'update_request_done'])->exists()) {
            throw new RuntimeException('Notices about requests for an update have been sent, and the record of them would no longer fit. Nothing was changed.');
        }

        DB::statement('alter table notice_deliveries drop constraint notice_deliveries_notice_valid');
        DB::statement('alter table notice_deliveries add constraint notice_deliveries_notice_valid check (notice in ('.self::NOTICES_BEFORE.'))');
    }
};
