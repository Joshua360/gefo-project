<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F05, step 10e: STAR. Kenya's STAR allocation for each GEF cycle from
 * GEF-5, by focal area, which the OFP enters; and each project's STAR use,
 * which staff enter from its GEF documents (S12). What a cycle has
 * programmed is the sum of its projects' STAR use. Both are internal data:
 * changes save at once, and the audit log keeps what they were (UJ5).
 */
return new class extends Migration
{
    private const array AREAS = ['biodiversity_usd', 'climate_change_usd', 'land_degradation_usd'];

    public function up(): void
    {
        Schema::create('star_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cycle_id')->unique()->constrained()->restrictOnDelete();
            // Null until the OFP enters it.
            $table->decimal('biodiversity_usd', 15, 2)->nullable();
            $table->decimal('climate_change_usd', 15, 2)->nullable();
            $table->decimal('land_degradation_usd', 15, 2)->nullable();
            // Where the figures come from, such as GEF's letter on the cycle's allocations.
            $table->text('note')->nullable();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('star_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained()->restrictOnDelete();
            // Zero where the project uses none of that focal area's allocation.
            $table->decimal('biodiversity_usd', 15, 2);
            $table->decimal('climate_change_usd', 15, 2);
            $table->decimal('land_degradation_usd', 15, 2);
            // Where the figures come from, such as the project's CEO endorsement letter.
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        foreach (['star_allocations', 'star_uses'] as $table) {
            foreach (self::AREAS as $column) {
                DB::statement("alter table {$table} add constraint {$table}_{$column}_not_negative check ({$column} is null or {$column} >= 0)");
            }

            DB::statement("alter table {$table} add constraint {$table}_note_present check (note is null or (length(btrim(note)) > 0 and length(note) <= 1000))");
        }
    }

    public function down(): void
    {
        foreach (['star_uses', 'star_allocations'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Kenya’s STAR allocations or projects’ STAR use have been entered, and rolling back would erase them. Nothing was changed.');
            }
        }

        Schema::dropIfExists('star_uses');
        Schema::dropIfExists('star_allocations');
    }
};
