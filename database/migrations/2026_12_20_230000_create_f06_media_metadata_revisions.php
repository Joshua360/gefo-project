<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $this->requirePostgres();

        // Uploaded originals are append-only. Corrections belong in their own history.
        Schema::create('cms_media_metadata_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_asset_id')->constrained('cms_media_assets')->restrictOnDelete();
            $table->unsignedInteger('revision_number');
            $table->string('title', 200);
            $table->string('alt_text', 300);
            $table->string('credit', 300)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->unique(['media_asset_id', 'revision_number'], 'cms_media_metadata_revision_unique');
            $table->index(['media_asset_id', 'created_at']);
        });
        DB::statement("ALTER TABLE cms_media_metadata_revisions ADD CONSTRAINT cms_media_metadata_revision_positive CHECK (revision_number > 0)");
        DB::statement("ALTER TABLE cms_media_metadata_revisions ADD CONSTRAINT cms_media_metadata_text_nonblank CHECK (length(btrim(title)) > 0 AND length(btrim(alt_text)) > 0)");
        DB::statement('CREATE TRIGGER gef_f06_append_only BEFORE UPDATE OR DELETE ON cms_media_metadata_revisions FOR EACH ROW EXECUTE FUNCTION gef_f06_cms_reject_history_mutation()');

        // Record the description at the moment an article draft is saved.
        // Already published historical article revisions retain their original fallback.
        Schema::table('cms_article_revisions', function (Blueprint $table): void {
            $table->string('media_image_alt', 300)->nullable();
        });
    }

    public function down(): void
    {
        $this->requirePostgres();
        if (DB::table('cms_media_metadata_revisions')->exists()
            || DB::table('cms_article_revisions')->whereNotNull('media_image_alt')->exists()) {
            throw new RuntimeException('Media metadata history or article snapshots exist. Use a reviewed backup rather than losing editorial history.');
        }
        Schema::table('cms_article_revisions', fn (Blueprint $table) => $table->dropColumn('media_image_alt'));
        Schema::dropIfExists('cms_media_metadata_revisions');
    }

    private function requirePostgres(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('F06 editorial media requires PostgreSQL.');
        }
    }
};
