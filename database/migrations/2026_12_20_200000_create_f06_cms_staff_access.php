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
            throw new RuntimeException('F06 staff access requires PostgreSQL.');
        }
        Schema::create('cms_staff_access', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->string('role', 16);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE cms_staff_access ADD CONSTRAINT cms_staff_role_valid CHECK (role IN ('editor','publisher'))");

        Schema::create('cms_staff_access_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 16);
            $table->string('previous_role', 16)->nullable();
            $table->string('new_role', 16)->nullable();
            $table->timestampTz('created_at');
            $table->index(['user_id', 'created_at']);
        });
        DB::statement("ALTER TABLE cms_staff_access_events ADD CONSTRAINT cms_staff_event_action_valid CHECK (action IN ('assigned','changed','revoked'))");
        DB::statement('CREATE TRIGGER gef_f06_append_only BEFORE UPDATE OR DELETE ON cms_staff_access_events FOR EACH ROW EXECUTE FUNCTION gef_f06_cms_reject_history_mutation()');
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') throw new RuntimeException('PostgreSQL required.');
        if (DB::table('cms_staff_access_events')->exists() || DB::table('cms_staff_access')->exists()) {
            throw new RuntimeException('CMS staff permissions/history exist. Restore from a reviewed backup; automatic rollback refused.');
        }
        Schema::dropIfExists('cms_staff_access_events');
        Schema::dropIfExists('cms_staff_access');
    }
};
