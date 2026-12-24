<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F02: the ratings in a project's annual Project Implementation Report (AS3),
 * on GEF's scales: development objective and implementation progress from
 * Highly Satisfactory to Highly Unsatisfactory, and risk from Low to High.
 * One set per project and PIR year, the GEF fiscal year ending 30 June.
 * Internal tracking data: it saves at once and every change is in the audit
 * log (UJ5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pir_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            // 2026 is the year from 1 July 2025 to 30 June 2026.
            $table->unsignedSmallInteger('pir_year');
            $table->string('objective_rating', 2);
            $table->string('progress_rating', 2);
            $table->string('risk_rating', 1);
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'pir_year']);
        });

        DB::statement("alter table pir_ratings add constraint pir_ratings_objective_valid check (objective_rating in ('HS', 'S', 'MS', 'MU', 'U', 'HU'))");
        DB::statement("alter table pir_ratings add constraint pir_ratings_progress_valid check (progress_rating in ('HS', 'S', 'MS', 'MU', 'U', 'HU'))");
        DB::statement("alter table pir_ratings add constraint pir_ratings_risk_valid check (risk_rating in ('L', 'M', 'S', 'H'))");
        DB::statement('alter table pir_ratings add constraint pir_ratings_year_valid check (pir_year between 1992 and 2100)');
    }

    public function down(): void
    {
        if (DB::table('pir_ratings')->exists()) {
            throw new RuntimeException('Projects have PIR ratings, and rolling back would delete them. Nothing was changed.');
        }

        Schema::dropIfExists('pir_ratings');
    }
};
