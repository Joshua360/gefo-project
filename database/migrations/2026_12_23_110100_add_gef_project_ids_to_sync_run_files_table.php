<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F01: the GEF project IDs of the Kenyan activities in each file a run read,
 * so the reconciliation report can compare GEF's feed with the portal
 * without downloading the files again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_run_files', function (Blueprint $table) {
            // Null for files read before this column existed, and for "not modified" answers.
            $table->jsonb('gef_project_ids')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sync_run_files', function (Blueprint $table) {
            $table->dropColumn('gef_project_ids');
        });
    }
};
