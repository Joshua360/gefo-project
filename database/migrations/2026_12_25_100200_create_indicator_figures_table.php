<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F02: an indicator's actual on a date, as the agency reports it (M07-005,
 * M07-011), with a note on where it comes from. One figure per indicator and
 * date. The project is stored too, and must be the indicator's, so a
 * project's figures can be listed and locked with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('indicator_figures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('indicator_id');
            $table->date('as_of');
            $table->decimal('value', 24, 4);
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['indicator_id', 'as_of']);
            $table->foreign(['indicator_id', 'project_id'])
                ->references(['id', 'project_id'])
                ->on('indicators')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('indicator_figures')->exists()) {
            throw new RuntimeException('Projects have figures for their results indicators, and rolling back would delete them. Nothing was changed.');
        }

        Schema::dropIfExists('indicator_figures');
    }
};
