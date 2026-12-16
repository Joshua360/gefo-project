<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $this->requirePostgres();
        foreach (['menu', 'setting'] as $kind) {
            $table = 'cms_'.$kind.'s';
            $history = 'cms_'.$kind.'_revisions';
            $owner = $kind.'_id';
            $key = $kind === 'menu' ? 'location' : 'key';
            Schema::create($table, function (Blueprint $t) use ($key): void {
                $t->id();
                $t->string($key, 30)->unique();
                $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $t->unsignedBigInteger('published_revision_id')->nullable();
                $t->timestampTz('published_at')->nullable();
                $t->timestampsTz();
            });
            Schema::create($history, function (Blueprint $t) use ($table, $owner, $kind): void {
                $t->id();
                $t->foreignId($owner)->constrained($table)->restrictOnDelete();
                $t->unsignedInteger('revision_number');
                $t->jsonb('content');
                $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $t->timestampTz('created_at');
                $t->unique([$owner, 'revision_number']);
                $t->unique([$owner, 'id'], 'cms_'.$kind.'_revision_owner_unique');
            });
            Schema::table($table, function (Blueprint $t) use ($kind, $owner, $history): void {
                $t->foreign(['id','published_revision_id'], 'cms_'.$kind.'_published_revision_fk')
                    ->references([$owner,'id'])->on($history)->restrictOnDelete();
            });
            $allowed = $kind === 'menu' ? "location IN ('header','footer')" : "key = 'site'";
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT cms_{$kind}_key_valid CHECK ({$allowed})");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT cms_{$kind}_publication_pair CHECK ((published_revision_id IS NULL) = (published_at IS NULL))");
            DB::statement("ALTER TABLE {$history} ADD CONSTRAINT cms_{$kind}_revision_valid CHECK (revision_number > 0 AND jsonb_typeof(content) = 'object')");
            if ($kind === 'menu') {
                DB::statement("ALTER TABLE {$history} ADD CONSTRAINT cms_menu_items_valid CHECK (CASE WHEN jsonb_typeof(content->'items') = 'array' THEN jsonb_array_length(content->'items') <= 20 ELSE false END)");
            }
            DB::statement("CREATE TRIGGER gef_f06_append_only BEFORE UPDATE OR DELETE ON {$history} FOR EACH ROW EXECUTE FUNCTION gef_f06_cms_reject_history_mutation()");
        }
        Schema::table('cms_activity_logs', function (Blueprint $t): void {
            $t->foreignId('menu_revision_id')->nullable()->constrained('cms_menu_revisions')->restrictOnDelete();
            $t->foreignId('setting_revision_id')->nullable()->constrained('cms_setting_revisions')->restrictOnDelete();
            $t->index('menu_revision_id');
            $t->index('setting_revision_id');
        });
        DB::statement('ALTER TABLE cms_activity_logs DROP CONSTRAINT cms_activity_one_target');
        DB::statement('ALTER TABLE cms_activity_logs ADD CONSTRAINT cms_activity_one_target CHECK (num_nonnulls(page_revision_id, article_revision_id, category_id, banner_revision_id, menu_revision_id, setting_revision_id) = 1)');
    }
    public function down(): void
    {
        $this->requirePostgres();
        if (DB::table('cms_menus')->exists() || DB::table('cms_settings')->exists()) {
            throw new RuntimeException('Rollback would discard CMS configuration history. Restore a reviewed backup instead.');
        }
        DB::statement('ALTER TABLE cms_activity_logs DROP CONSTRAINT cms_activity_one_target');
        DB::statement('ALTER TABLE cms_activity_logs ADD CONSTRAINT cms_activity_one_target CHECK (num_nonnulls(page_revision_id, article_revision_id, category_id, banner_revision_id) = 1)');
        Schema::table('cms_activity_logs', function (Blueprint $t): void {
            foreach (['menu_revision_id','setting_revision_id'] as $column) {
                $t->dropForeign([$column]); $t->dropIndex([$column]); $t->dropColumn($column);
            }
        });
        foreach (['setting','menu'] as $kind) {
            Schema::table('cms_'.$kind.'s', fn (Blueprint $t) => $t->dropForeign('cms_'.$kind.'_published_revision_fk'));
            Schema::dropIfExists('cms_'.$kind.'_revisions');
            Schema::dropIfExists('cms_'.$kind.'s');
        }
    }
    private function requirePostgres(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') throw new RuntimeException('F06 navigation and settings require PostgreSQL.');
    }
};
