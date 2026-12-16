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
        foreach (['page', 'article'] as $kind) {
            $table = 'cms_'.$kind.'_revisions';
            // PostgreSQL supplies the default to historical rows without UPDATE triggers.
            Schema::table($table, function (Blueprint $table): void {
                $table->string('body_format', 8)->default('plain');
            });
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT cms_{$kind}_body_format_check CHECK (body_format IN ('plain', 'html'))");
        }
        Schema::table('cms_activity_logs', function (Blueprint $table): void {
            $table->foreignId('category_id')->nullable()->constrained('cms_categories')->restrictOnDelete();
            $table->index('category_id');
        });
        DB::statement('ALTER TABLE cms_activity_logs DROP CONSTRAINT cms_activity_one_revision');
        DB::statement('ALTER TABLE cms_activity_logs ADD CONSTRAINT cms_activity_one_target CHECK (num_nonnulls(page_revision_id, article_revision_id, category_id) = 1)');
    }

    public function down(): void
    {
        $this->requirePostgres();
        if (DB::table('cms_activity_logs')->whereNotNull('category_id')->exists()
            || DB::table('cms_page_revisions')->where('body_format', 'html')->exists()
            || DB::table('cms_article_revisions')->where('body_format', 'html')->exists()) {
            throw new \RuntimeException('Rollback would lose CMS formatting or category audit history. Restore a reviewed pre-upgrade backup instead.');
        }
        DB::statement('ALTER TABLE cms_activity_logs DROP CONSTRAINT cms_activity_one_target');
        DB::statement('ALTER TABLE cms_activity_logs ADD CONSTRAINT cms_activity_one_revision CHECK ((page_revision_id IS NULL) <> (article_revision_id IS NULL))');
        Schema::table('cms_activity_logs', function (Blueprint $table): void {
            $table->dropForeign(['category_id']);
            $table->dropIndex(['category_id']);
            $table->dropColumn('category_id');
        });
        foreach (['article', 'page'] as $kind) {
            $table = 'cms_'.$kind.'_revisions';
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT cms_{$kind}_body_format_check");
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn('body_format'));
        }
    }

    private function requirePostgres(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new \RuntimeException('F06 CMS rich content requires PostgreSQL.');
        }
    }
};
