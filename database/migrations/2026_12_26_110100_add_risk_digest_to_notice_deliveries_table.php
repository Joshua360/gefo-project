<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F05, step 10c: the approvers' weekly risk summary is a notice like 9d's
 * daily digest, recorded under Notices sent. Its day is the Monday of its
 * week, and both digests can fall on a Monday, so the rule of one digest
 * per person per day becomes one of each kind.
 *
 * Rolling back refuses once a weekly summary has been sent, as the record
 * of it would no longer fit the table's rules.
 */
return new class extends Migration
{
    private const string NOTICES_BEFORE = "'approval_submitted', 'approval_resubmitted', 'approval_approved', 'approval_returned', 'approval_rejected', 'approvals_digest', 'test'";

    public function up(): void
    {
        DB::statement('alter table notice_deliveries drop constraint notice_deliveries_notice_valid');
        DB::statement('alter table notice_deliveries add constraint notice_deliveries_notice_valid check (notice in ('.self::NOTICES_BEFORE.", 'risk_digest'))");
        DB::statement('alter table notice_deliveries drop constraint notice_deliveries_digest_valid');
        DB::statement("alter table notice_deliveries add constraint notice_deliveries_digest_valid check ((digest_on is not null) = (notice in ('approvals_digest', 'risk_digest')))");
        DB::statement('drop index notice_deliveries_one_digest_a_day');
        DB::statement('create unique index notice_deliveries_one_digest_a_day on notice_deliveries (user_id, notice, digest_on) where digest_on is not null');
    }

    public function down(): void
    {
        if (Schema::hasTable('notice_deliveries') && DB::table('notice_deliveries')->where('notice', 'risk_digest')->exists()) {
            throw new RuntimeException('Weekly risk summaries have been sent, and the record of them would no longer fit. Nothing was changed.');
        }

        DB::statement('drop index notice_deliveries_one_digest_a_day');
        DB::statement('create unique index notice_deliveries_one_digest_a_day on notice_deliveries (user_id, digest_on) where digest_on is not null');
        DB::statement('alter table notice_deliveries drop constraint notice_deliveries_digest_valid');
        DB::statement("alter table notice_deliveries add constraint notice_deliveries_digest_valid check ((digest_on is not null) = (notice = 'approvals_digest'))");
        DB::statement('alter table notice_deliveries drop constraint notice_deliveries_notice_valid');
        DB::statement('alter table notice_deliveries add constraint notice_deliveries_notice_valid check (notice in ('.self::NOTICES_BEFORE.'))');
    }
};
