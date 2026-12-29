<?php

namespace App\Modules\PublicPortal\Services\Cms;

use App\Modules\PublicPortal\Models\Cms\CmsActivityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/** Read-only presentation of the existing append-only audit log. */
final class CmsAuditEntry
{
    public const TARGETS = [
        'page' => 'Website page',
        'article' => 'News article',
        'banner' => 'Homepage banner',
        'menu' => 'Navigation menu',
        'setting' => 'Website settings',
        'category' => 'News category',
    ];

    public static function column(string $kind): ?string
    {
        if (!isset(self::TARGETS[$kind])) return null;
        return $kind === 'category' ? 'category_id' : $kind.'_revision_id';
    }

    public static function kind(CmsActivityLog $entry): ?string
    {
        foreach (self::TARGETS as $kind => $label) {
            if ($entry->getAttribute(self::column($kind)) !== null) return $kind;
        }
        return null;
    }

    /** Resolve owner and revision numbers from actual revision records, not audit JSON. */
    public static function withReferences(Builder $query): Builder
    {
        $query->select('cms_activity_logs.*')->with('actor:id,name,email');
        foreach (self::TARGETS as $kind => $label) {
            if ($kind === 'category') continue;
            $table = 'cms_'.$kind.'_revisions';
            $reference = 'cms_activity_logs.'.self::column($kind);
            $query->addSelect([
                'audit_'.$kind.'_owner' => DB::table($table)->select($kind.'_id')->whereColumn($table.'.id', $reference),
                'audit_'.$kind.'_version' => DB::table($table)->select('revision_number')->whereColumn($table.'.id', $reference),
            ]);
        }
        return $query;
    }

    public static function label(CmsActivityLog $entry): string
    {
        $kind = self::kind($entry);
        if ($kind === null) return 'Unknown target';
        if ($kind === 'category') return self::TARGETS[$kind].' #'.$entry->category_id;
        $owner = $entry->getAttribute('audit_'.$kind.'_owner');
        $version = $entry->getAttribute('audit_'.$kind.'_version');
        return self::TARGETS[$kind].' #'.($owner ?? '?').' / V'.($version ?? '?').' (revision #'.$entry->getAttribute(self::column($kind)).')';
    }

    public static function historyUrl(CmsActivityLog $entry): ?string
    {
        $kind = self::kind($entry);
        if ($kind === null || $kind === 'category') return null;
        $route = LocalPublicationService::HISTORY[$kind] ?? null;
        $owner = (int) $entry->getAttribute('audit_'.$kind.'_owner');
        $version = (int) $entry->getAttribute('audit_'.$kind.'_version');
        if (!$route || $owner < 1 || $version < 1 || !Route::has($route)) return null;
        return route($route, [$kind => $owner, 'revision' => $version]);
    }

    public static function actions(): array
    {
        $actions = ['draft.created'=>'Draft created (page/article)', 'draft.revised'=>'Draft revised (page/article)', 'category.created'=>'Category created'];
        foreach (['banner','menu','setting'] as $kind) {
            $actions[$kind.'.draft.created'] = self::TARGETS[$kind].' draft created';
            $actions[$kind.'.draft.revised'] = self::TARGETS[$kind].' draft revised';
        }
        foreach (['page','article','banner','menu','setting'] as $kind) {
            $actions[$kind.'.demo.published'] = self::TARGETS[$kind].' published (local demo)';
            $actions[$kind.'.demo.withdrawn'] = self::TARGETS[$kind].' withdrawn (local demo)';
            $actions[$kind.'.cms.published'] = self::TARGETS[$kind].' published (CMS)';
            $actions[$kind.'.cms.withdrawn'] = self::TARGETS[$kind].' withdrawn (CMS)';
        }
        return $actions;
    }

    public static function pointerChange(CmsActivityLog $entry): ?string
    {
        if (!preg_match('/\.(?:demo|cms)\.(?:published|withdrawn)\z/', $entry->action)) return null;
        $data = $entry->details ?? [];
        $from = $data['previous_published_revision_id'] ?? null;
        $to = $data['new_published_revision_id'] ?? null;
        return ($from === null ? 'None' : '#'.(int)$from).' -> '.($to === null ? 'None' : '#'.(int)$to);
    }
}
