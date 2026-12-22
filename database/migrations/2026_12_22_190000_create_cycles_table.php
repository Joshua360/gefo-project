<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** F01: GEF funding cycles, kept as data so a new cycle needs no code release. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cycles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('name', 64);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamps();
        });

        DB::statement('alter table cycles add constraint cycles_dates_in_order check (ends_on > starts_on)');
        // The code is part of the public cycle page's URL: keep it to the
        // pattern that page's route accepts.
        DB::statement("alter table cycles add constraint cycles_code_format check (code ~ '^[A-Z][A-Z0-9]*(-[A-Z0-9]+)*$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('cycles');
    }
};
