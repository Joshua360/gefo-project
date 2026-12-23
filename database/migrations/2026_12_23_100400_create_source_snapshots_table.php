<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F01: the raw IATI activity behind each project, kept whenever it changes,
 * with its hash. Used to show and undo what a sync changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sync_run_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('feed', 32);
            $table->char('sha256', 64);
            $table->text('payload');
            $table->timestamp('created_at');

            $table->index(['project_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_snapshots');
    }
};
