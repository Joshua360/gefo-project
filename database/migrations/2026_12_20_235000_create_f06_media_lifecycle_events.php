<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('GEF F06 media lifecycle requires PostgreSQL.');
        }

        Schema::create('cms_media_lifecycle_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_asset_id')->constrained('cms_media_assets')->restrictOnDelete();
            $table->string('action', 12);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->index(['media_asset_id', 'id']);
        });
        DB::statement("ALTER TABLE cms_media_lifecycle_events ADD CONSTRAINT cms_media_lifecycle_action_valid CHECK (action IN ('trashed', 'restored'))");
        DB::statement('CREATE TRIGGER gef_f06_append_only BEFORE UPDATE OR DELETE ON cms_media_lifecycle_events FOR EACH ROW EXECUTE FUNCTION gef_f06_cms_reject_history_mutation()');
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('GEF F06 media lifecycle requires PostgreSQL.');
        }
        if (DB::table('cms_media_lifecycle_events')->exists()) {
            throw new RuntimeException('Media trash/restoration history exists. Restore an approved backup instead of dropping it.');
        }
        Schema::dropIfExists('cms_media_lifecycle_events');
    }
};
