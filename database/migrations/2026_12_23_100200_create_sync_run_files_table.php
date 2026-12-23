<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F01: each of GEF's files a sync run fetched. The version details let the
 * next run download a file only if it changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_run_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sync_run_id')->constrained()->cascadeOnDelete();
            $table->string('feed', 32);
            $table->string('origin', 16);
            $table->text('url')->nullable();
            // True when the server answered "not modified", so nothing was downloaded.
            $table->boolean('not_modified');
            $table->string('etag')->nullable();
            $table->string('last_modified', 64)->nullable();
            $table->char('sha256', 64)->nullable();
            $table->integer('bytes')->nullable();
            // The generated-datetime GEF wrote in the file.
            $table->timestamp('generated_at')->nullable();
            $table->integer('activities_total')->nullable();
            $table->integer('activities_kept')->nullable();
            $table->timestamps();

            $table->unique(['sync_run_id', 'feed']);
            $table->index(['feed', 'id']);
        });

        DB::statement("alter table sync_run_files add constraint sync_run_files_origin_valid check (origin in ('gef', 'iati_copy', 'upload'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_run_files');
    }
};
