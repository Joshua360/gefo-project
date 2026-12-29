<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE cms_page_revisions DROP CONSTRAINT IF EXISTS cms_page_template_key_check');
        DB::statement("ALTER TABLE cms_page_revisions ADD CONSTRAINT cms_page_template_key_check CHECK (template_key IN ('standard', 'home_v1', 'about_v1', 'cycles_v1', 'projects_v1', 'news_v1', 'gallery_v1', 'documents_v1', 'community_v1', 'contact_v1'))");
    }

    public function down(): void
    {
        $used = DB::table('cms_page_revisions')->whereNotIn('template_key', ['standard', 'home_v1'])->exists();
        if ($used) {
            throw new RuntimeException('Cannot roll back: revisions use an inner-page template.');
        }
        DB::statement('ALTER TABLE cms_page_revisions DROP CONSTRAINT IF EXISTS cms_page_template_key_check');
        DB::statement("ALTER TABLE cms_page_revisions ADD CONSTRAINT cms_page_template_key_check CHECK (template_key IN ('standard', 'home_v1'))");
    }
};
