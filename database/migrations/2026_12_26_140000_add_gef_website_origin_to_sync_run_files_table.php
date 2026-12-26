<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * F01, step 3c (D21): the sync also reads GEF's project database export,
 * which comes from gef.org, so a run's files gain that origin.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table sync_run_files drop constraint sync_run_files_origin_valid');
        DB::statement("alter table sync_run_files add constraint sync_run_files_origin_valid check (origin in ('gef', 'iati_copy', 'upload', 'gef_website'))");
    }

    public function down(): void
    {
        if (DB::table('sync_run_files')->where('origin', 'gef_website')->exists()) {
            throw new RuntimeException('Runs have recorded GEF’s project database export from gef.org, and rolling back would refuse those records. Nothing was changed.');
        }

        DB::statement('alter table sync_run_files drop constraint sync_run_files_origin_valid');
        DB::statement("alter table sync_run_files add constraint sync_run_files_origin_valid check (origin in ('gef', 'iati_copy', 'upload'))");
    }
};
