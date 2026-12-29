<?php

namespace App\Modules\PublicPortal\Console;

use App\Modules\PublicPortal\Models\Cms\CmsActivityLog;
use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Services\Cms\CmsAccess;
use App\Modules\PublicPortal\Services\Cms\CmsContentEditorialChecks;
use App\Modules\PublicPortal\Services\Cms\CmsContentReviewWorkflow;
use App\Modules\PublicPortal\Services\Cms\CmsPageEditorialReview;
use App\Modules\PublicPortal\Services\Cms\CmsPageReviewWorkflow;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaLibrary;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaMetadata;
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Local, read-only acceptance inventory of CURRENT CMS drafts and releases.
 * This is not a replacement for browser, accessibility or security testing.
 */
final class CmsAcceptanceAuditCommand extends Command
{
    protected $signature = 'gef:cms:acceptance
        {--details : Display individual findings}
        {--strict : Treat review warnings and missing default-page CMS records as failures}';

    protected $description = 'Read-only F06 audit: page coverage, revisions, releases, approvals, navigation and referenced media (local only).';

    private array $errors = [];
    private array $warnings = [];
    private array $notes = [];
    private array $rows = [];

    private const DEFAULT_PAGES = [
        'home', 'about', 'cycles', 'projects', 'news',
        'gallery', 'documents', 'community', 'contact',
    ];

    public function handle(
        CmsPageEditorialReview $pages,
        CmsContentEditorialChecks $content,
        CmsPageReviewWorkflow $pageReviews,
        CmsContentReviewWorkflow $contentReviews,
    ): int {
        // Fail closed BEFORE reading CMS data. This command is for the local
        // development or disposable test database, never a hosted database.
        if (!CmsAccess::isDevelopment()) {
            $this->error('STOP: Acceptance auditing is local/testing only.');
            return self::FAILURE;
        }
        try {
            $connection = DB::connection();
            $host = $connection->getConfig('host');
            $name = $connection->selectOne('SELECT current_database() AS name')->name ?? null;
            $expected = app()->environment('testing') ? 'gef_platform_test' : 'gef_platform';
            if ($connection->getDriverName() !== 'pgsql'
                || !in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
                || $name !== $expected) {
                $this->error('STOP: Expected local PostgreSQL '.$expected.' on localhost. No CMS records were audited.');
                return self::FAILURE;
            }
        } catch (Throwable) {
            $this->error('STOP: Cannot verify the isolated local PostgreSQL connection. Check your local .env settings.');
            return self::FAILURE;
        }

        $tables = [
            'cms_pages', 'cms_page_revisions', 'cms_articles', 'cms_article_revisions',
            'cms_banners', 'cms_banner_revisions', 'cms_menus', 'cms_menu_revisions',
            'cms_settings', 'cms_setting_revisions', 'cms_page_review_events',
            'cms_content_review_events', 'cms_media_assets', 'cms_media_metadata_revisions',
            'cms_media_lifecycle_events', 'cms_activity_logs',
            'cms_staff_access', 'cms_staff_access_events',
        ];
        foreach ($tables as $table) {
            if (!Schema::hasTable($table)) {
                $this->problem('Schema', $table.' is missing. Run the local F06 migrations before acceptance testing.');
            }
        }
        if ($this->errors !== []) {
            $this->display();
            return self::FAILURE;
        }

        foreach ([
            'gef.portal.home', 'gef.portal.about', 'gef.portal.cycles.index',
            'gef.portal.projects.index', 'gef.portal.news.index', 'gef.portal.gallery',
            'gef.portal.documents', 'gef.portal.community', 'gef.portal.contact',
            'gef.portal.pages.show', 'gef.cms.pages.history',
            'gef.cms.pages.full-preview', 'gef.cms.release',
            'gef.cms.pages.review', 'gef.cms.content.review',
        ] as $route) {
            if (!Route::has($route)) {
                $this->problem('Route', $route.' is not registered.');
            }
        }

        $approvalRequired = config('gef_cms.require_editorial_approval', false) === true;
        $pageApprovalRequired = $approvalRequired || config('gef_cms.require_page_review_approval', false) === true;
        $existingPageSlugs = [];

        foreach (LocalPublicationService::TYPES as $kind => $class) {
            // Inspect both latest draft and published pointer; the two may
            // intentionally differ. Never assume latestRevision is public.
            try {
                $records = $class::query()->with(['latestRevision', 'publishedRevision'])
                    ->orderBy('id')->get();
            } catch (Throwable $exception) {
                $this->problem($kind, 'Unable to inspect CMS records: '.$exception->getMessage());
                continue;
            }
            foreach ($records as $record) {
                $identity = $kind.' #'.$record->getKey().' ('.($record->slug ?? $record->location ?? $record->key ?? '-').')';
                if ($kind === 'page') {
                    $existingPageSlugs[] = (string) $record->slug;
                }
                $latest = $record->latestRevision;
                $published = $record->publishedRevision;
                $pointer = (int) ($record->published_revision_id ?? 0);
                $date = $record->published_at;
                $publicNow = $pointer > 0 && $date !== null && $date->lte(now());
                $this->rows[] = [
                    ucfirst($kind), (string) ($record->slug ?? $record->location ?? $record->key ?? $record->getKey()),
                    $latest ? 'v'.$latest->revision_number : '-',
                    $publicNow ? 'v'.($published?->revision_number ?? '?') : ($pointer ? 'Scheduled' : 'Draft only'),
                ];
                if ($latest === null) {
                    $this->problem($identity, 'No saved revision exists.');
                    continue;
                }
                if (($pointer > 0) !== ($date !== null)) {
                    $this->problem($identity, 'Published revision pointer and publication date disagree.');
                }
                if ($pointer > 0 && ($published === null || (int) $published->getKey() !== $pointer
                    || (int) $published->getAttribute($kind.'_id') !== (int) $record->getKey())) {
                    $this->problem($identity, 'Published pointer does not resolve to a revision owned by this record.');
                    continue;
                }
                if ($pointer > 0 && $date?->isFuture()) {
                    $this->note($identity, 'Publication is scheduled for a future date.');
                }
                if ($pointer > 0 && (int) $latest->getKey() !== $pointer) {
                    $this->note($identity, 'A newer private draft exists. The published pointer is unchanged.');
                }
                // An unfinished draft is normal and must never count as a live
                // content failure. Report its blockers as editorial warnings.
                if (!$publicNow || (int) $latest->getKey() !== $pointer) {
                    $this->inspectRevision($kind, $record, $latest, $identity.' draft', $pages, $content, false);
                }
                if ($pointer > 0 && $published !== null) {
                    $this->inspectRevision($kind, $record, $published, $identity.' published', $pages, $content, true);
                    try {
                        $approved = $kind === 'page'
                            ? $pageReviews->approved($published)
                            : $contentReviews->approved($published);
                        // An authorized CMS publisher may publish by clicking Save.
                        // That audited decision is distinct from editorial review approval.
                        $directPublisherSave = $kind === 'page' && CmsActivityLog::query()
                            ->where('page_revision_id', $published->getKey())
                            ->whereIn('action', ['page.demo.direct_published', 'page.cms.direct_published'])
                            ->get()
                            ->contains(static fn (CmsActivityLog $event): bool =>
                                (int) ($event->details['new_published_revision_id'] ?? 0) === $pointer
                                && ($event->details['publication_method'] ?? '') === 'authorized_publisher_save');
                        if (!$approved && !$directPublisherSave) {
                            if (($kind === 'page' && $pageApprovalRequired) || ($kind !== 'page' && $approvalRequired)) {
                                $this->problem($identity, 'Published revision lacks the required approval for that exact revision.');
                            } else {
                                $this->note($identity, 'The published revision predates approval or approval is optional locally.');
                            }
                        } elseif (!$approved && $directPublisherSave) {
                            $this->note($identity, 'Current revision was saved and published directly by an authorized CMS publisher.');
                        }
                    } catch (Throwable $exception) {
                        $this->problem($identity, 'Could not inspect review decision: '.$exception->getMessage());
                    }
                    if ($kind === 'menu') {
                        $this->inspectPublishedMenu($published, $identity);
                    }
                }
            }
        }

        $this->inspectMediaLibrary();

        foreach (array_diff(self::DEFAULT_PAGES, $existingPageSlugs) as $slug) {
            $this->warning('Page template', $slug.' uses the portal fallback; no CMS page record exists yet.');
        }

        $this->display();
        if ($this->errors !== [] || ($this->option('strict') && $this->warnings !== [])) {
            $this->error('F06 acceptance audit needs attention; this is not a production-readiness sign-off.');
            return self::FAILURE;
        }
        $this->info('Read-only F06 audit complete. Browser testing and the regression suite are still required.');
        return self::SUCCESS;
    }

    private function inspectRevision(
        string $kind, Model $record, Model $revision, string $identity,
        CmsPageEditorialReview $pages, CmsContentEditorialChecks $content, bool $published,
    ): void {
        try {
            $result = $kind === 'page'
                ? $pages->inspect($record, $revision)
                : $content->inspect($kind, $record, $revision);
            foreach ($result['blockers'] as $blocker) {
                if ($published) $this->problem($identity, $blocker);
                else $this->warning($identity, 'Draft needs attention: '.$blocker);
            }
            foreach ($result['warnings'] as $warning) {
                $this->warning($identity, $warning);
            }
        } catch (Throwable $exception) {
            if ($published) $this->problem($identity, 'Could not validate published revision: '.$exception->getMessage());
            else $this->warning($identity, 'Could not validate draft: '.$exception->getMessage());
        }
    }

    /** Expose custom links deliberately suppressed by the public menu reader. */
    private function inspectPublishedMenu(Model $revision, string $identity): void
    {
        foreach (($revision->content['items'] ?? []) as $item) {
            if (!is_array($item) || !($item['enabled'] ?? false) || ($item['target'] ?? null) !== 'page') continue;
            $slug = $item['page_slug'] ?? null;
            $pagePublished = is_string($slug) && CmsPage::query()->published()->where('slug', $slug)->exists();
            if (!$pagePublished) {
                $this->warning($identity, 'A custom-page navigation link is hidden because its target is unpublished or missing: '.(string) $slug);
            }
        }
    }

    /** Media not referenced by releases is a warning, not a live-site failure. */
    private function inspectMediaLibrary(): void
    {
        try {
            $disk = Storage::disk(EditorialMediaLibrary::DISK);
            $missing = 0;
            $unreviewed = 0;
            $trashed = 0;
            foreach (CmsMediaAsset::query()->with(['latestMetadata', 'latestLifecycleEvent'])->lazy(100) as $asset) {
                if ($asset->isTrashed()) {
                    $trashed++;
                    continue;
                }
                if (! $disk->exists($asset->storage_path)) $missing++;
                if (!app(EditorialMediaMetadata::class)->isReady($asset)) $unreviewed++;
            }
            if ($missing) $this->warning('Media library', $missing.' non-trashed image file(s) are missing from private storage.');
            if ($unreviewed) $this->warning('Media library', $unreviewed.' image(s) still require description review.');
            $this->note('Media library', $trashed.' image(s) are safely in Trash.');
        } catch (Throwable $exception) {
            $this->problem('Media library', 'Unable to audit private media: '.$exception->getMessage());
        }
    }

    private function problem(string $subject, string $message): void { $this->errors[] = $subject.': '.$message; }
    private function warning(string $subject, string $message): void { $this->warnings[] = $subject.': '.$message; }
    private function note(string $subject, string $message): void { $this->notes[] = $subject.': '.$message; }

    private function display(): void
    {
        $this->line('GEF F06 | Local CMS acceptance inventory (read-only)');
        if ($this->rows !== []) $this->table(['Family', 'Record', 'Latest draft', 'Public state'], $this->rows);
        $this->line('Blocking findings: '.count($this->errors).' | Editorial warnings: '.count($this->warnings).' | Notes: '.count($this->notes));
        if ($this->option('details')) {
            foreach ($this->errors as $message) $this->error('FAIL: '.$message);
            foreach ($this->warnings as $message) $this->warn('WARN: '.$message);
            foreach ($this->notes as $message) $this->line('INFO: '.$message);
        } elseif ($this->errors !== []) {
            $this->warn('Run again with --details to see blockers.');
        }
        $this->line('No records were created, modified, published, withdrawn or deleted.');
    }
}
