<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F01: a run is recorded when it is requested, before a queue worker starts
 * it, so a run can be "queued" and has no start time until it starts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_runs', function (Blueprint $table) {
            $table->timestamp('started_at')->nullable()->change();
        });

        DB::statement('alter table sync_runs drop constraint sync_runs_status_valid');
        DB::statement("alter table sync_runs add constraint sync_runs_status_valid check (status in ('queued', 'running', 'succeeded', 'up_to_date', 'failed'))");
        // Only a run that never started has no start time.
        DB::statement("alter table sync_runs add constraint sync_runs_started check (started_at is not null or status in ('queued', 'failed'))");
    }

    public function down(): void
    {
        DB::table('sync_runs')->where('status', 'queued')->update([
            'status' => 'failed',
            'error' => 'The run had not started when the queued status was removed.',
            'finished_at' => now(),
        ]);
        DB::statement('update sync_runs set started_at = created_at where started_at is null');

        DB::statement('alter table sync_runs drop constraint sync_runs_started');
        DB::statement('alter table sync_runs drop constraint sync_runs_status_valid');
        DB::statement("alter table sync_runs add constraint sync_runs_status_valid check (status in ('running', 'succeeded', 'up_to_date', 'failed'))");

        Schema::table('sync_runs', function (Blueprint $table) {
            $table->timestamp('started_at')->nullable(false)->change();
        });
    }
};
