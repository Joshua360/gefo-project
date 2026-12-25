<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F02: what a project measures, as staff track it (M07-005): a name, a unit,
 * and the baseline and target where they are known. A GEF result can be
 * tracked here with GEF's target, but the row is the portal's own: the sync
 * never changes it. Internal tracking data: it saves at once and every change
 * is in the audit log (UJ5). Names are unique within a project, whatever
 * their case.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('indicators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('name', 300);
            $table->string('unit', 100);
            // Null when unknown: a missing value is flagged, never read as zero.
            $table->decimal('baseline', 24, 4)->nullable();
            $table->decimal('target', 24, 4)->nullable();
            $table->date('target_date')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            // indicator_figures refers to both, so a figure's project is its indicator's.
            $table->unique(['id', 'project_id']);
        });

        DB::statement('create unique index indicators_name_unique on indicators (project_id, lower(name))');
        DB::statement('alter table indicators add constraint indicators_name_present check (length(btrim(name)) > 0)');
        DB::statement('alter table indicators add constraint indicators_unit_present check (length(btrim(unit)) > 0)');
        // Progress is measured from the baseline to the target, so they must differ.
        DB::statement('alter table indicators add constraint indicators_target_not_baseline check (baseline is null or target is null or target <> baseline)');
    }

    public function down(): void
    {
        if (DB::table('indicators')->exists()) {
            throw new RuntimeException('Projects have results indicators, and rolling back would delete them. Nothing was changed.');
        }

        Schema::dropIfExists('indicators');
    }
};
