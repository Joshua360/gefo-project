<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F01: staff corrections to fields GEF publishes. The GEF value stays in the
 * gef_ column; when GEF changes a corrected field, the sync records a
 * conflict instead of applying it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('field', 64);
            $table->jsonb('value');
            $table->text('reason');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'field']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_overrides');
    }
};
