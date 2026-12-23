<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F01: GEF files an approver uploaded because GEF's host and IATI's copy were
 * both down. They are kept in the database, not on disk, so the queue worker
 * can read them even when it runs on another server than the web app, and so
 * the run's input stays on record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sync_run_id')->constrained()->cascadeOnDelete();
            $table->string('feed', 32);
            // The name the file had on the uploader's computer; shown, never used as a path.
            $table->string('file_name')->nullable();
            $table->char('sha256', 64);
            $table->integer('bytes');
            $table->text('content');
            $table->timestamps();

            $table->unique(['sync_run_id', 'feed']);
        });

        DB::statement('alter table sync_uploads add constraint sync_uploads_bytes_positive check (bytes > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_uploads');
    }
};
