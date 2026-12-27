<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F01, step 3d (D21): what GEF's project database export says of a project
 * that GEF's IATI files don't: its countries and scope, its type and the
 * fund its grant comes from. Staff also set focal areas and the cycle, so
 * GEF's own values of those are kept beside the ones the portal shows, and
 * the sync can tell GEF's changes from staff's.
 *
 * Allowed values are written out here, not read from the enums, so this
 * migration means the same whenever it runs.
 */
return new class extends Migration
{
    private const string GEF_FOCAL_AREAS = '["Biodiversity", "Climate Change", "International Waters", "Land Degradation", "Chemicals & Waste"]';

    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('gef_scope', 16)->nullable();
            $table->jsonb('gef_countries')->default('[]');
            $table->string('gef_project_type', 32)->nullable();
            $table->string('gef_funding_source', 32)->nullable();
            // GEF's own values, beside gef_focal_areas and cycle_id, which the portal shows.
            $table->jsonb('gef_database_focal_areas')->nullable();
            $table->foreignId('gef_database_cycle_id')->nullable()->constrained('cycles')->restrictOnDelete();
        });

        DB::statement("alter table projects add constraint projects_scope_valid check (gef_scope in ('national', 'regional', 'global'))");
        DB::statement("alter table projects add constraint projects_countries_valid check (jsonb_typeof(gef_countries) = 'array')");
        DB::statement("alter table projects add constraint projects_project_type_valid check (gef_project_type in ('full_size', 'medium_size', 'enabling_activity', 'programme', 'gbff'))");
        DB::statement("alter table projects add constraint projects_funding_source_valid check (gef_funding_source in ('gef_trust_fund', 'ldcf', 'sccf', 'cbit', 'gbff', 'npif', 'multi_trust_fund'))");
        DB::statement("alter table projects add constraint projects_database_focal_areas_valid check (jsonb_typeof(gef_database_focal_areas) = 'array' and jsonb_array_length(gef_database_focal_areas) > 0 and gef_database_focal_areas <@ '".self::GEF_FOCAL_AREAS."'::jsonb)");
    }

    public function down(): void
    {
        // Synced projects without an IATI identifier came from GEF's project database only.
        $onlyInDatabase = DB::table('projects')->where('source', 'iati')->whereNull('iati_identifier')->count();

        if ($onlyInDatabase > 0) {
            throw new RuntimeException("{$onlyInDatabase} projects come from GEF’s project database only. The sync before step 3d would take them for gone from GEF’s feed and stop every run. Nothing was changed.");
        }

        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('gef_database_cycle_id');
            $table->dropColumn(['gef_scope', 'gef_countries', 'gef_project_type', 'gef_funding_source', 'gef_database_focal_areas']);
        });
    }
};
