<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $this->requirePostgres();
        DB::statement("ALTER TABLE cms_page_revisions ADD COLUMN content_blocks jsonb NOT NULL DEFAULT '[]'::jsonb");
        DB::statement("ALTER TABLE cms_page_revisions ADD CONSTRAINT cms_page_blocks_array CHECK (jsonb_typeof(content_blocks) = 'array' AND jsonb_array_length(content_blocks) <= 20)");
        Schema::create('cms_banners', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 160)->unique();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('published_revision_id')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
        });
        Schema::create('cms_banner_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('banner_id')->constrained('cms_banners')->restrictOnDelete();
            $table->unsignedInteger('revision_number');
            $table->string('title', 200);
            $table->text('summary')->nullable();
            $table->string('image_key', 40);
            $table->string('image_alt', 200);
            $table->string('cta_label', 80)->nullable();
            $table->string('cta_target', 40)->nullable();
            $table->unsignedInteger('sort_order')->default(100);
            $table->boolean('enabled')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->unique(['banner_id', 'revision_number']);
            $table->unique(['banner_id', 'id'], 'cms_banner_revision_owner_unique');
        });
        Schema::table('cms_banners', function (Blueprint $table): void {
            $table->foreign(['id', 'published_revision_id'], 'cms_banner_published_revision_fk')->references(['banner_id', 'id'])->on('cms_banner_revisions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE cms_banners ADD CONSTRAINT cms_banner_slug_format CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')");
        DB::statement('ALTER TABLE cms_banners ADD CONSTRAINT cms_banner_publication_pair CHECK ((published_revision_id IS NULL) = (published_at IS NULL))');
        DB::statement('ALTER TABLE cms_banner_revisions ADD CONSTRAINT cms_banner_revision_valid CHECK (revision_number > 0 AND sort_order BETWEEN 0 AND 9999 AND length(btrim(title)) > 0 AND length(btrim(image_alt)) > 0 AND ((cta_label IS NULL) = (cta_target IS NULL)))');
        DB::statement('CREATE TRIGGER gef_f06_append_only BEFORE UPDATE OR DELETE ON cms_banner_revisions FOR EACH ROW EXECUTE FUNCTION gef_f06_cms_reject_history_mutation()');
        Schema::table('cms_activity_logs', function (Blueprint $table): void {
            $table->foreignId('banner_revision_id')->nullable()->constrained('cms_banner_revisions')->restrictOnDelete();
            $table->index('banner_revision_id');
        });
        DB::statement('ALTER TABLE cms_activity_logs DROP CONSTRAINT cms_activity_one_target');
        DB::statement('ALTER TABLE cms_activity_logs ADD CONSTRAINT cms_activity_one_target CHECK (num_nonnulls(page_revision_id, article_revision_id, category_id, banner_revision_id) = 1)');
    }
    public function down(): void
    {
        $this->requirePostgres();
        if (DB::table('cms_banners')->exists() || DB::table('cms_activity_logs')->whereNotNull('banner_revision_id')->exists() || DB::table('cms_page_revisions')->whereRaw("content_blocks <> '[]'::jsonb")->exists()) {
            throw new RuntimeException('Rollback would discard banner or block history. Use a reviewed backup instead.');
        }
        DB::statement('ALTER TABLE cms_activity_logs DROP CONSTRAINT cms_activity_one_target');
        DB::statement('ALTER TABLE cms_activity_logs ADD CONSTRAINT cms_activity_one_target CHECK (num_nonnulls(page_revision_id, article_revision_id, category_id) = 1)');
        Schema::table('cms_activity_logs', function (Blueprint $table): void {
            $table->dropForeign(['banner_revision_id']);
            $table->dropIndex(['banner_revision_id']);
            $table->dropColumn('banner_revision_id');
        });
        Schema::table('cms_banners', fn (Blueprint $table) => $table->dropForeign('cms_banner_published_revision_fk'));
        Schema::dropIfExists('cms_banner_revisions');
        Schema::dropIfExists('cms_banners');
        DB::statement('ALTER TABLE cms_page_revisions DROP CONSTRAINT cms_page_blocks_array');
        Schema::table('cms_page_revisions', fn (Blueprint $table) => $table->dropColumn('content_blocks'));
    }
    private function requirePostgres(): void {
        if (DB::connection()->getDriverName() !== 'pgsql') { throw new RuntimeException('F06 banner and content blocks require PostgreSQL.'); }
    }
};
