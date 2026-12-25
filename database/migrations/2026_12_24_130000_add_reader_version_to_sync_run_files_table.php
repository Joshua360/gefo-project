<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F01: which version of the normaliser read each file. A file an older
 * version read is downloaded and read again at the next run, so projects get
 * what the normaliser has learned to read since (GefActivityNormaliser::READER_VERSION).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_run_files', function (Blueprint $table) {
            // Null for files read before this column existed, and for "not modified" answers.
            $table->unsignedSmallInteger('reader_version')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sync_run_files', function (Blueprint $table) {
            $table->dropColumn('reader_version');
        });
    }
};
