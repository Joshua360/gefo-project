<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Append-only human editorial decisions for non-page CMS revision families. */
return new class extends Migration
{
    public function up(): void
    {
        $this->requirePostgres();

        Schema::create('cms_content_review_events', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 16);
            foreach (['article', 'banner', 'menu', 'setting'] as $kind) {
                $table->unsignedBigInteger($kind.'_id')->nullable();
                $table->unsignedBigInteger($kind.'_revision_id')->nullable();
                $table->foreign([$kind.'_id', $kind.'_revision_id'], 'cms_content_review_'.$kind.'_owner_fk')
                    ->references([$kind.'_id', 'id'])->on('cms_'.$kind.'_revisions')->restrictOnDelete();
                $table->index([$kind.'_revision_id', 'id'], 'cms_content_review_'.$kind.'_latest_idx');
            }
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 20);
            $table->text('note')->nullable();
            $table->timestampTz('created_at');
        });

        $pairs = [];
        foreach (['article', 'banner', 'menu', 'setting'] as $kind) {
            $pairs[] = "(kind = '{$kind}' AND {$kind}_id IS NOT NULL AND {$kind}_revision_id IS NOT NULL)";
        }
        DB::statement('ALTER TABLE cms_content_review_events ADD CONSTRAINT cms_content_review_kind_valid CHECK (('.implode(' OR ', $pairs).') AND num_nonnulls(article_id, banner_id, menu_id, setting_id) = 1 AND num_nonnulls(article_revision_id, banner_revision_id, menu_revision_id, setting_revision_id) = 1)');
        DB::statement("ALTER TABLE cms_content_review_events ADD CONSTRAINT cms_content_review_action_valid CHECK (action IN ('submitted', 'approved', 'changes_requested'))");
        DB::statement("ALTER TABLE cms_content_review_events ADD CONSTRAINT cms_content_review_note_valid CHECK (char_length(coalesce(note, '')) <= 1500 AND (action <> 'changes_requested' OR length(btrim(coalesce(note, ''))) > 0))");
        DB::statement('CREATE TRIGGER gef_f06_append_only BEFORE UPDATE OR DELETE ON cms_content_review_events FOR EACH ROW EXECUTE FUNCTION gef_f06_cms_reject_history_mutation()');
    }

    public function down(): void
    {
        $this->requirePostgres();
        if (Schema::hasTable('cms_content_review_events') && DB::table('cms_content_review_events')->exists()) {
            throw new RuntimeException('Editorial decisions are immutable. Restore a reviewed local database backup instead of deleting them.');
        }
        Schema::dropIfExists('cms_content_review_events');
    }

    private function requirePostgres(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('GEF CMS editorial review history requires PostgreSQL.');
        }
    }
};
