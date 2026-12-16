<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->requirePostgres();

        Schema::create('cms_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 160)->unique();
            $table->string('name', 200);
            $table->timestampsTz();
        });

        foreach (['page', 'article'] as $kind) {
            $content = 'cms_'.$kind.'s';
            $revisions = 'cms_'.$kind.'_revisions';
            $owner = $kind.'_id';

            Schema::create($content, function (Blueprint $table): void {
                $table->id();
                $table->string('slug', 160)->unique();
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->unsignedBigInteger('published_revision_id')->nullable();
                $table->timestampTz('published_at')->nullable();
                $table->timestampsTz();
                $table->index('published_at');
            });

            Schema::create($revisions, function (Blueprint $table) use ($kind, $content, $owner): void {
                $table->id();
                $table->foreignId($owner)->constrained($content)->restrictOnDelete();
                $table->unsignedInteger('revision_number');
                $table->string('title', 200);
                $table->text('summary')->nullable();
                $table->longText('body');
                if ($kind === 'article') {
                    $table->foreignId('category_id')->nullable()->constrained('cms_categories')->restrictOnDelete();
                }
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->timestampTz('created_at');
                $table->unique([$owner, 'revision_number']);
                // PostgreSQL requires a unique target for the composite foreign key.
                $table->unique([$owner, 'id'], 'cms_'.$kind.'_revision_owner_unique');
            });

            Schema::table($content, function (Blueprint $table) use ($kind, $owner, $revisions): void {
                $table->foreign(['id', 'published_revision_id'], 'cms_'.$kind.'_published_revision_fk')
                    ->references([$owner, 'id'])->on($revisions)->restrictOnDelete();
            });

            DB::statement("ALTER TABLE {$content} ADD CONSTRAINT cms_{$kind}_publication_pair CHECK ((published_revision_id IS NULL) = (published_at IS NULL))");
            DB::statement("ALTER TABLE {$revisions} ADD CONSTRAINT cms_{$kind}_revision_positive CHECK (revision_number > 0)");
            DB::statement("ALTER TABLE {$revisions} ADD CONSTRAINT cms_{$kind}_title_nonblank CHECK (length(btrim(title)) > 0)");
            DB::statement("ALTER TABLE {$content} ADD CONSTRAINT cms_{$kind}_slug_format CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')");
        }

        DB::statement("ALTER TABLE cms_categories ADD CONSTRAINT cms_category_slug_format CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')");

        Schema::create('cms_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 80);
            $table->foreignId('page_revision_id')->nullable()->constrained('cms_page_revisions')->restrictOnDelete();
            $table->foreignId('article_revision_id')->nullable()->constrained('cms_article_revisions')->restrictOnDelete();
            $table->jsonb('details')->nullable();
            $table->timestampTz('created_at');
            $table->index(['actor_id', 'created_at']);
            $table->index('page_revision_id');
            $table->index('article_revision_id');
        });

        DB::statement('ALTER TABLE cms_activity_logs ADD CONSTRAINT cms_activity_one_revision CHECK ((page_revision_id IS NULL) <> (article_revision_id IS NULL))');

        // Protect revision history and the editorial audit from accidental updates/deletes.
        // This is not a security boundary against a PostgreSQL owner/administrator.
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION gef_f06_cms_reject_history_mutation() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'GEF CMS history is append-only: % on %', TG_OP, TG_TABLE_NAME
        USING ERRCODE = '55000';
END;
$$;
SQL);
        foreach (['cms_page_revisions', 'cms_article_revisions', 'cms_activity_logs'] as $history) {
            DB::statement("CREATE TRIGGER gef_f06_append_only BEFORE UPDATE OR DELETE ON {$history} FOR EACH ROW EXECUTE FUNCTION gef_f06_cms_reject_history_mutation()");
        }
    }

    public function down(): void
    {
        $this->requirePostgres();
        Schema::dropIfExists('cms_activity_logs');
        foreach (['article', 'page'] as $kind) {
            Schema::table('cms_'.$kind.'s', function (Blueprint $table) use ($kind): void {
                $table->dropForeign('cms_'.$kind.'_published_revision_fk');
            });
            Schema::dropIfExists('cms_'.$kind.'_revisions');
            Schema::dropIfExists('cms_'.$kind.'s');
        }
        Schema::dropIfExists('cms_categories');
        DB::statement('DROP FUNCTION IF EXISTS gef_f06_cms_reject_history_mutation()');
    }

    private function requirePostgres(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new \RuntimeException('F06 CMS migrations require PostgreSQL. Check DB_CONNECTION.');
        }
    }
};
