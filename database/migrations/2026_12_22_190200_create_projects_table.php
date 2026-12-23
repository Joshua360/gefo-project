<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F01: one row per GEF project in Kenya.
 *
 * Columns starting with gef_ hold what the GEF publishes: the sync writes them,
 * and staff correct them only through overrides. The other columns are local.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('gef_project_id', 32)->unique();
            $table->string('source', 16);
            $table->string('visibility', 16)->default('draft')->index();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('cycle_id')->nullable()->constrained()->restrictOnDelete();

            $table->text('gef_title');
            $table->text('gef_description')->nullable();
            $table->string('gef_stage', 32);
            $table->jsonb('gef_focal_areas')->default('[]');
            $table->decimal('gef_grant_usd', 15, 2)->nullable();
            $table->decimal('gef_co_financing_usd', 15, 2)->nullable();
            $table->date('gef_start_date')->nullable();
            $table->date('gef_end_date')->nullable();
            // The date of the GEF data this row was last updated from.
            $table->date('gef_source_as_of')->nullable();

            $table->timestamps();
        });

        DB::statement("alter table projects add constraint projects_source_valid check (source in ('iati', 'manual'))");
        DB::statement("alter table projects add constraint projects_visibility_valid check (visibility in ('draft', 'published'))");
        DB::statement("alter table projects add constraint projects_published_has_date check (visibility <> 'published' or published_at is not null)");
        DB::statement('alter table projects add constraint projects_amounts_not_negative check (gef_grant_usd >= 0 and gef_co_financing_usd >= 0)');
        DB::statement('alter table projects add constraint projects_dates_in_order check (gef_end_date >= gef_start_date)');
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
