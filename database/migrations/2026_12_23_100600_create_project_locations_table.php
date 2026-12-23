<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** F01: places a project works in, from GEF's feed or entered by staff. Counties come later. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('source', 16);
            $table->text('name');
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->timestamps();

            $table->index('project_id');
        });

        DB::statement("alter table project_locations add constraint project_locations_source_valid check (source in ('iati', 'manual'))");
        DB::statement('alter table project_locations add constraint project_locations_point_complete check ((latitude is null) = (longitude is null))');
        DB::statement('alter table project_locations add constraint project_locations_point_valid check (latitude between -90 and 90 and longitude between -180 and 180)');
    }

    public function down(): void
    {
        Schema::dropIfExists('project_locations');
    }
};
