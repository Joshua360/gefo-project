<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** F01: which agencies implement or execute each project. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_project', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $table->string('role', 16);
            $table->timestamps();

            $table->primary(['project_id', 'agency_id', 'role']);
            $table->index('agency_id');
        });

        DB::statement("alter table agency_project add constraint agency_project_role_valid check (role in ('implementing', 'executing'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_project');
    }
};
