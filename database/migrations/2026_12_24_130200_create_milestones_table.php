<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F02: a project's milestones, as the agency or the OFP plans and reports
 * them. Internal tracking data: it saves at once and every change is in the
 * audit log (UJ5). A delay keeps the planned date and adds the new one, so the
 * dashboard can flag delayed milestones (step 10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('title', 200);
            $table->date('planned_on');
            $table->string('status', 16)->default('planned');
            $table->date('completed_on')->nullable();
            // The new date of a delayed milestone; the planned date stays as it was.
            $table->date('revised_on')->nullable();
            // Why it is delayed or cancelled; required for those.
            $table->text('status_note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'planned_on']);
        });

        DB::statement("alter table milestones add constraint milestones_status_valid check (status in ('planned', 'done', 'delayed', 'cancelled'))");
        DB::statement('alter table milestones add constraint milestones_title_present check (length(btrim(title)) > 0)');
        DB::statement("alter table milestones add constraint milestones_done_has_date check ((status = 'done') = (completed_on is not null))");
        DB::statement("alter table milestones add constraint milestones_delay_has_date check ((status = 'delayed') = (revised_on is not null))");
        DB::statement('alter table milestones add constraint milestones_delay_is_later check (revised_on > planned_on)');
        DB::statement("alter table milestones add constraint milestones_reason_given check (status not in ('delayed', 'cancelled') or coalesce(length(btrim(status_note)), 0) > 0)");
    }

    public function down(): void
    {
        if (DB::table('milestones')->exists()) {
            throw new RuntimeException('Projects have milestones, and rolling back would delete them. Nothing was changed.');
        }

        Schema::dropIfExists('milestones');
    }
};
