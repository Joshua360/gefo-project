<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Step 10a: staff set a project's focal areas (GEF's files don't carry
 * them), and the public pages show and filter on them by name. The database
 * accepts only a list of GEF's five, by the names FocalArea gives; an empty
 * list means none are set yet. The names are written out here, not read
 * from FocalArea, so this migration means the same whenever it runs.
 */
return new class extends Migration
{
    private const string GEF_FOCAL_AREAS = '["Biodiversity", "Climate Change", "International Waters", "Land Degradation", "Chemicals & Waste"]';

    public function up(): void
    {
        $outside = DB::table('projects')
            ->whereRaw("not (jsonb_typeof(gef_focal_areas) = 'array' and gef_focal_areas <@ ?::jsonb)", [self::GEF_FOCAL_AREAS])
            ->orderBy('id')
            ->limit(20)
            ->pluck('gef_project_id');

        if ($outside->isNotEmpty()) {
            throw new RuntimeException('These projects have focal areas that aren’t GEF’s: GEF '.$outside->implode(', GEF ')
                .'. Set them to GEF’s names first. Nothing was changed.');
        }

        DB::statement("alter table projects add constraint projects_focal_areas_valid check (jsonb_typeof(gef_focal_areas) = 'array' and gef_focal_areas <@ '".self::GEF_FOCAL_AREAS."'::jsonb)");
    }

    public function down(): void
    {
        DB::statement('alter table projects drop constraint projects_focal_areas_valid');
    }
};
