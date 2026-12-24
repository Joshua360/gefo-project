<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F01, step 6b: a staff correction keeps GEF's own value beside ours. This
 * replaces the rule in the create_project_overrides migration: the project's
 * column (or agencies, or locations) now holds the value the portal shows, so
 * every page, filter, total and export shows the correction without looking
 * it up. The sync compares GEF's files with gef_value instead.
 *
 * Either value may be empty: staff may keep a field empty that GEF fills, and
 * GEF may empty a field staff filled. No correction existed before this step,
 * so nothing needs converting; rolling back refuses once one does.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_overrides', function (Blueprint $table) {
            // What GEF publishes for the field now, as the sync compares it.
            $table->jsonb('gef_value')->nullable();
            // The corrected value, as the project shows it.
            $table->jsonb('value')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('project_overrides')->exists()) {
            throw new RuntimeException('Projects have corrections that keep GEF\'s value, and rolling back would lose it. Nothing was changed.');
        }

        Schema::table('project_overrides', function (Blueprint $table) {
            $table->dropColumn('gef_value');
            $table->jsonb('value')->nullable(false)->change();
        });
    }
};
