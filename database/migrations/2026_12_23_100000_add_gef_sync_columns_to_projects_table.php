<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** F01: the fields the GEF sync reads from GEF's IATI files. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // GEF's full IATI identifier, such as XI-BRIDGE-6385676864-18. Null for manual projects.
            $table->string('iati_identifier', 64)->nullable()->unique();
            // True while the cycle is the sync's guess from the approval date,
            // until staff confirm it against the GEF website.
            $table->boolean('cycle_is_derived')->default(false);
            $table->date('gef_approval_date')->nullable();
            // The OECD sector names GEF lists, such as "Biodiversity". These are
            // not GEF focal areas, which staff set.
            $table->jsonb('gef_sectors')->default('[]');
            // The names GEF gives for the partners executing the project.
            $table->jsonb('gef_executing_partners')->default('[]');
            // Kenya's share of a multi-country project, as GEF reports it: 100 for national projects.
            $table->decimal('gef_kenya_share_percent', 7, 4)->nullable();
            // When the project stopped appearing in GEF's feed. It is never deleted.
            $table->timestamp('gef_left_feed_at')->nullable();
        });

        DB::statement('alter table projects add constraint projects_kenya_share_valid check (gef_kenya_share_percent between 0 and 100)');
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn([
                'iati_identifier', 'cycle_is_derived', 'gef_approval_date', 'gef_sectors',
                'gef_executing_partners', 'gef_kenya_share_percent', 'gef_left_feed_at',
            ]);
        });
    }
};
