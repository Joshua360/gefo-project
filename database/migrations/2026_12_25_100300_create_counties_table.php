<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kenya's 47 counties. The code is the county's number in the First Schedule
 * of the Constitution, which the Kenya National Bureau of Statistics also
 * uses; names are as commonly written. The list is fixed by law, so the
 * migration adds it and no seeder needs to run.
 */
return new class extends Migration
{
    private const array COUNTIES = [
        1 => 'Mombasa', 2 => 'Kwale', 3 => 'Kilifi', 4 => 'Tana River', 5 => 'Lamu',
        6 => 'Taita-Taveta', 7 => 'Garissa', 8 => 'Wajir', 9 => 'Mandera', 10 => 'Marsabit',
        11 => 'Isiolo', 12 => 'Meru', 13 => 'Tharaka-Nithi', 14 => 'Embu', 15 => 'Kitui',
        16 => 'Machakos', 17 => 'Makueni', 18 => 'Nyandarua', 19 => 'Nyeri', 20 => 'Kirinyaga',
        21 => "Murang'a", 22 => 'Kiambu', 23 => 'Turkana', 24 => 'West Pokot', 25 => 'Samburu',
        26 => 'Trans Nzoia', 27 => 'Uasin Gishu', 28 => 'Elgeyo-Marakwet', 29 => 'Nandi', 30 => 'Baringo',
        31 => 'Laikipia', 32 => 'Nakuru', 33 => 'Narok', 34 => 'Kajiado', 35 => 'Kericho',
        36 => 'Bomet', 37 => 'Kakamega', 38 => 'Vihiga', 39 => 'Bungoma', 40 => 'Busia',
        41 => 'Siaya', 42 => 'Kisumu', 43 => 'Homa Bay', 44 => 'Migori', 45 => 'Kisii',
        46 => 'Nyamira', 47 => 'Nairobi',
    ];

    public function up(): void
    {
        Schema::create('counties', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('code')->unique();
            $table->string('name', 60)->unique();
        });

        DB::statement('alter table counties add constraint counties_code_valid check (code between 1 and 47)');

        DB::table('counties')->insert(array_map(
            static fn (int $code, string $name): array => ['code' => $code, 'name' => $name],
            array_keys(self::COUNTIES),
            self::COUNTIES,
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('counties');
    }
};
