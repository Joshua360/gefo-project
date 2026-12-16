<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $this->requirePostgres();
        Schema::create('cms_media_assets', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 200);
            $table->string('alt_text', 300);
            $table->string('credit', 300)->nullable();
            $table->string('storage_path', 100)->unique();
            $table->string('mime_type', 30);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->index(['created_at', 'id']);
        });
        DB::statement("ALTER TABLE cms_media_assets ADD CONSTRAINT cms_media_image_valid CHECK (mime_type IN ('image/jpeg','image/png','image/webp') AND size_bytes BETWEEN 1 AND 16777216 AND width BETWEEN 1 AND 6000 AND height BETWEEN 1 AND 6000 AND width::bigint * height <= 12000000 AND sha256 ~ '^[0-9a-f]{64}$')");
        DB::statement("ALTER TABLE cms_media_assets ADD CONSTRAINT cms_media_path_valid CHECK (storage_path ~ '^[0-9a-f]{32}[.](jpg|png|webp)$' AND ((mime_type = 'image/jpeg' AND right(storage_path,4) = '.jpg') OR (mime_type = 'image/png' AND right(storage_path,4) = '.png') OR (mime_type = 'image/webp' AND right(storage_path,5) = '.webp')))");
        // The existing Phase 4 history function rejects UPDATE and DELETE.
        DB::statement('CREATE TRIGGER gef_f06_append_only BEFORE UPDATE OR DELETE ON cms_media_assets FOR EACH ROW EXECUTE FUNCTION gef_f06_cms_reject_history_mutation()');
    }

    public function down(): void
    {
        $this->requirePostgres();
        if (DB::table('cms_media_assets')->exists()) {
            throw new RuntimeException('Media records exist. Restore a reviewed database and file backup instead.');
        }
        Schema::dropIfExists('cms_media_assets');
    }

    private function requirePostgres(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') throw new RuntimeException('F06 editorial media requires PostgreSQL.');
    }
};
