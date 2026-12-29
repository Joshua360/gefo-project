<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('GEF page review history requires PostgreSQL.');
        }

        Schema::create('cms_page_review_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained('cms_pages')->restrictOnDelete();
            $table->unsignedBigInteger('page_revision_id');
            $table->foreign(['page_id', 'page_revision_id'], 'cms_page_review_revision_owner_fk')
                ->references(['page_id', 'id'])->on('cms_page_revisions')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 20);
            $table->text('note')->nullable();
            $table->timestampTz('created_at');
            $table->index(['page_revision_id', 'id'], 'cms_page_review_revision_latest_idx');
            $table->index(['page_id', 'id'], 'cms_page_review_page_latest_idx');
        });
        DB::statement("ALTER TABLE cms_page_review_events ADD CONSTRAINT cms_page_review_action_valid CHECK (action IN ('submitted','approved','changes_requested'))");
        DB::statement("ALTER TABLE cms_page_review_events ADD CONSTRAINT cms_page_review_note_valid CHECK (char_length(coalesce(note,'')) <= 1500 AND (action <> 'changes_requested' OR length(btrim(coalesce(note,''))) > 0))");
        DB::statement('CREATE TRIGGER gef_f06_append_only BEFORE UPDATE OR DELETE ON cms_page_review_events FOR EACH ROW EXECUTE FUNCTION gef_f06_cms_reject_history_mutation()');
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('GEF page review history requires PostgreSQL.');
        }
        if (DB::table('cms_page_review_events')->exists()) {
            throw new RuntimeException('Page review history is immutable. Use a reviewed database backup instead of discarding it.');
        }
        Schema::dropIfExists('cms_page_review_events');
    }
};
