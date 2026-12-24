<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F02: how much of the GEF grant the agency says it has disbursed, in total,
 * by a date (AS2). Shown beside GEF's own payments (gef_disbursements).
 * Internal tracking data: it saves at once and every change is in the audit
 * log (UJ5). One figure per project and date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reported_disbursements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->date('as_of');
            // The total disbursed by that date, not the amount since the last figure.
            $table->decimal('cumulative_usd', 15, 2);
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'as_of']);
        });

        DB::statement('alter table reported_disbursements add constraint reported_disbursements_not_negative check (cumulative_usd >= 0)');
    }

    public function down(): void
    {
        if (DB::table('reported_disbursements')->exists()) {
            throw new RuntimeException('Projects have disbursement figures, and rolling back would delete them. Nothing was changed.');
        }

        Schema::dropIfExists('reported_disbursements');
    }
};
