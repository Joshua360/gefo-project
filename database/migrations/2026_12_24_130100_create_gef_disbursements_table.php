<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F01: the payments GEF lists for each project in its files. Only the sync
 * writes them, replacing a project's payments when GEF's list changes. They
 * are GEF's figures for the whole project, which for a regional project
 * covers every country. A negative amount reverses an earlier payment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gef_disbursements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->date('disbursed_on');
            $table->decimal('amount_usd', 15, 2);
            $table->timestamp('created_at');

            $table->unique(['project_id', 'disbursed_on', 'amount_usd']);
        });

        DB::statement('alter table gef_disbursements add constraint gef_disbursements_amount_not_zero check (amount_usd <> 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('gef_disbursements');
    }
};
