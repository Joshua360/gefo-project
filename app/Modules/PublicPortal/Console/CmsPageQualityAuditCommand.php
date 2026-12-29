<?php

namespace App\Modules\PublicPortal\Console;

use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Services\Cms\CmsAccess;
use App\Modules\PublicPortal\Services\Cms\CmsPageEditorialReview;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/** Read-only local acceptance inventory; it never publishes or edits records. */
final class CmsPageQualityAuditCommand extends Command
{
    protected $signature = 'gef:cms:page-audit {--details : Show each blocker and warning}';
    protected $description = 'Audit draft readiness for the nine GEF portal pages and custom CMS pages (local only).';

    public function handle(CmsPageEditorialReview $reviewer): int
    {
        if (!CmsAccess::isDevelopment()) {
            $this->error('Page auditing is restricted to local and testing environments.');
            return self::FAILURE;
        }
        if (!Schema::hasTable('cms_pages') || !Schema::hasTable('cms_page_revisions')) {
            $this->error('CMS tables have not been migrated in this local database.');
            return self::FAILURE;
        }
        $pages = CmsPage::query()->with('latestRevision')->orderBy('slug')->get()->keyBy('slug');
        $slugs = array_unique(array_merge(
            ['home', 'about', 'cycles', 'projects', 'news', 'gallery', 'documents', 'community', 'contact'],
            $pages->keys()->all()
        ));
        $rows = [];
        $problems = 0;
        foreach ($slugs as $slug) {
            $page = $pages->get($slug);
            if ($page === null) {
                $rows[] = [$slug, '-', 'Portal fallback (no CMS page)', '-'];
                continue;
            }
            $revision = $page->latestRevision;
            if ($revision === null) {
                $rows[] = [$slug, '-', 'Missing saved revision', '1 blocker'];
                $problems++;
                continue;
            }
            $review = $reviewer->inspect($page, $revision);
            $problems += count($review['blockers']) > 0 ? 1 : 0;
            $publication = $page->published_at?->lte(now()) && $page->published_revision_id
                ? ((string) $page->published_revision_id === (string) $revision->getKey() ? 'Published' : 'Published + draft')
                : 'Draft only';
            $rows[] = [$slug, 'v'.$revision->revision_number, $publication, $review['label']];
            if ($this->option('details')) {
                foreach ($review['blockers'] as $problem) $this->error('  '.$slug.': '.$problem);
                foreach ($review['warnings'] as $warning) $this->warn('  '.$slug.': '.$warning);
            }
        }
        $this->table(['Page', 'Latest', 'Publication', 'Editorial review'], $rows);
        $this->line('This audit checks saved revisions only. Visual, factual and accessibility acceptance still require human review.');
        return $problems === 0 ? self::SUCCESS : self::FAILURE;
    }
}
