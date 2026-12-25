<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F02: the counties a project works in, chosen by staff. GEF's files give
 * places with coordinates but no county, so they are only a hint. Every
 * change is in the audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('county_project', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('county_id')->constrained()->restrictOnDelete();

            $table->primary(['project_id', 'county_id']);
            $table->index('county_id');
        });
    }

    public function down(): void
    {
        if (DB::table('county_project')->exists()) {
            throw new RuntimeException('Projects have counties, and rolling back would delete them. Nothing was changed.');
        }

        Schema::dropIfExists('county_project');
    }
};
