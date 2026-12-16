<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $this->postgres();
        Schema::table('cms_banner_revisions', function (Blueprint $table): void {
            $table->foreignId('media_asset_id')->nullable()->constrained('cms_media_assets')->restrictOnDelete();
        });
        Schema::table('cms_article_revisions', function (Blueprint $table): void {
            $table->foreignId('media_asset_id')->nullable()->constrained('cms_media_assets')->restrictOnDelete();
        });
        // Page Builder references are stored inside the existing JSONB content_blocks.
        // The draft service validates their IDs when a revision is saved.
    }
    public function down(): void
    {
        $this->postgres();
        if (DB::table('cms_banner_revisions')->whereNotNull('media_asset_id')->exists()
            || DB::table('cms_article_revisions')->whereNotNull('media_asset_id')->exists()) {
            throw new \RuntimeException('Saved editorial media references exist. Restore a reviewed database backup instead.');
        }
        Schema::table('cms_article_revisions', function (Blueprint $table): void {
            $table->dropForeign(['media_asset_id']); $table->dropColumn('media_asset_id');
        });
        Schema::table('cms_banner_revisions', function (Blueprint $table): void {
            $table->dropForeign(['media_asset_id']); $table->dropColumn('media_asset_id');
        });
    }
    private function postgres(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new \RuntimeException('GEF F06 CMS media references require PostgreSQL.');
        }
    }
};
