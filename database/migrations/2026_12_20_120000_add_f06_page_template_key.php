<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('cms_page_revisions', function (Blueprint $table): void {
            $table->string('template_key', 30)->default('standard');
        });
        DB::statement("ALTER TABLE cms_page_revisions ADD CONSTRAINT cms_page_template_key_check CHECK (template_key IN ('standard', 'home_v1'))");
    }

    public function down(): void
    {
        if (DB::table('cms_page_revisions')->where('template_key', 'home_v1')->exists()) {
            throw new RuntimeException('Cannot roll back a homepage template while saved revisions use it.');
        }
        DB::statement('ALTER TABLE cms_page_revisions DROP CONSTRAINT cms_page_template_key_check');
        Schema::table('cms_page_revisions', function (Blueprint $table): void {
            $table->dropColumn('template_key');
        });
    }
};
