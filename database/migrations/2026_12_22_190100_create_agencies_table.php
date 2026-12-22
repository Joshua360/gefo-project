<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** F01: GEF agencies and the partners that execute projects. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agencies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            // The IATI organisation identifier, where known. The sync matches on it.
            $table->string('iati_org_ref', 64)->nullable()->unique();
            // One of the GEF's own partner agencies, as opposed to an executing partner.
            $table->boolean('is_gef_agency')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agencies');
    }
};
