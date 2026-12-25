<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F01: the results GEF lists for each project in its files: for its newer
 * projects, the GEF core indicators with a target and GEF's actual. Only the
 * sync writes them, replacing a project's results when GEF's list changes.
 * For a regional project they cover every country. A value GEF doesn't give
 * is null: unknown is not zero.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gef_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            // What is measured, such as "Area of land and ecosystems under restoration".
            $table->text('indicator');
            // What it is counted in, such as "Hectares".
            $table->text('unit')->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->decimal('target', 24, 4)->nullable();
            $table->decimal('actual', 24, 4)->nullable();
            $table->timestamp('created_at');

            $table->index('project_id');
        });

        DB::statement('alter table gef_results add constraint gef_results_indicator_present check (length(btrim(indicator)) > 0)');
        DB::statement('alter table gef_results add constraint gef_results_period_in_order check (period_start is null or period_end is null or period_end >= period_start)');
    }

    public function down(): void
    {
        Schema::dropIfExists('gef_results');
    }
};
