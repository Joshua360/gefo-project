<?php

namespace App\Modules\PublicPortal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PublicPortal\Services\PresentationContent;
use App\Modules\PublicPortal\Services\Cms\PublishedPortalContent;
use App\Modules\PublicPortal\Services\Cms\PortalPageTemplates;
use App\Modules\PublicPortal\Models\Cms\CmsPageRevision;
use App\Shared\Contracts\PortfolioSummary;
use App\Shared\Contracts\PublicDocumentCatalog;
use App\Shared\Contracts\PublicInsightsService;
use App\Shared\Contracts\PublicProjectCatalog;
use App\Shared\Contracts\PublicProjectProgress;
use App\Shared\DTOs\PublicProjectData;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class PresentationController extends Controller
{
    public function __construct(
        private PublicProjectCatalog $catalog,
        private PortfolioSummary $summary,
        private PublicProjectProgress $progress,
        private PublicDocumentCatalog $documents,
        private PublicInsightsService $insights,
        private PresentationContent $content,
        private PublishedPortalContent $published,
    ) {}

    private function page(string $name, array $data = []): View
    {
        return view('gef-portal-preview::'.$name, array_merge([
            'navigation' => $this->content->navigation(),
            'siteSettings' => $this->published->settings(),
            'headerMenu' => $this->published->menu('header'),
            'footerMenu' => $this->published->menu('footer'),
        ], $data));
    }

    private function query(Request $request, string $key): string
    {
        $value = $request->query($key, '');
        return is_string($value) && preg_match('/^.{0,120}/us', trim($value), $match) === 1
            ? $match[0] : '';
    }

    public function home(): View
    {
        return $this->homeView($this->published->page('home'));
    }

    /** Only called by the separately authenticated, local-only CMS preview controller. */
    public function homePreview(CmsPageRevision $revision): View
    {
        return $this->homeView($revision, true);
    }

    private function homeView(?CmsPageRevision $revision, bool $preview = false): View
    {
        return $this->page('home', [
            'summary' => $this->summary->getSummary(),
            'projects' => array_slice($this->catalog->listPublished(), 0, 3),
            'articles' => array_slice($this->published->articles(), 0, 3),
            'blockArticles' => array_slice($this->published->articles(), 0, 6),
            'banners' => $this->published->banners(),
            'cmsPage' => $revision,
            'blockProjects' => array_slice($this->catalog->listPublished(), 0, 6),
            'cmsPreview' => $preview,
        ]);
    }

    public function about(): View { return $this->editorialPage('about'); }

    /** Page editor preview uses a saved revision, never the public publication pointer. */
    public function pagePreview(CmsPageRevision $revision, string $slug): View
    {
        return match ($slug) {
            'home' => $this->homeView($revision, true),
            'about', 'contact', 'help' => $this->editorialPage($slug, $revision, true),
            'cycles' => $this->cyclesView($revision, true),
            'projects' => $this->directory(request(), null, $revision, true),
            'news' => $this->newsView($revision, true),
            'gallery' => $this->innerPage('gallery', [], $revision, true),
            'documents' => $this->documentsView(request(), $revision, true),
            'community' => $this->innerPage('community', [], $revision, true),
            default => $this->page('cms-page', ['cmsPage' => $revision, 'pageSlug' => $slug,
                'blockProjects' => array_slice($this->catalog->listPublished(), 0, 6), 'cmsPreview' => true]),
        };
    }

    /** Page-specific templates apply only to explicitly published or selected revisions. */
    private function innerPage(string $slug, array $data = [], ?CmsPageRevision $selected = null, bool $preview = false): View
    {
        $revision = $selected ?? $this->published->page($slug);
        $data += ['blockProjects' => array_slice($this->catalog->listPublished(), 0, 6),
            'blockArticles' => $this->published->articles()];
        if ($revision !== null && $revision->template_key === PortalPageTemplates::keyFor($slug)) {
            return $this->page($slug, array_merge($data, ['cmsPage' => $revision, 'cmsPreview' => $preview]));
        }
        // Preserve previous behavior on legacy published About/Contact revisions.
        if ($revision !== null && in_array($slug, ['about', 'contact', 'help'], true)) {
            return $this->page('cms-page', array_merge($data, [
                'cmsPage' => $revision, 'pageSlug' => $slug, 'cmsPreview' => $preview,
            ]));
        }
        // Until the first explicit publication, fixed pages retain their existing designs.
        return $this->page($slug, $data);
    }

    private function editorialPage(string $slug, ?CmsPageRevision $selected = null, bool $preview = false): View
    {
        if (!in_array($slug, ['about', 'contact', 'help'], true)) {
            abort(404);
        }
        return $this->innerPage($slug, [], $selected, $preview);
    }

    public function customPage(string $slug): View
    {
        // Standard pages retain /portal/pages/{slug}; fixed pages use canonical routes.
        abort_if(in_array($slug, ['home', 'help', ...array_keys(PortalPageTemplates::KEYS)], true), 404);
        $revision = $this->published->page($slug);
        abort_if($revision === null, 404);
        return $this->page('cms-page', ['cmsPage' => $revision, 'pageSlug' => $slug,
            'blockProjects' => array_slice($this->catalog->listPublished(), 0, 6)]);
    }

    public function cycles(): View { return $this->cyclesView(); }

    private function cyclesView(?CmsPageRevision $selected = null, bool $preview = false): View
    {
        $counts = array_count_values(array_map(static fn (PublicProjectData $p): string => $p->cycle, $this->catalog->listPublished()));
        return $this->innerPage('cycles', ['cycles' => $this->content->cycles(), 'counts' => $counts], $selected, $preview);
    }

    public function cycle(Request $request, string $cycle): View
    {
        return $this->directory($request, $cycle);
    }

    public function projects(Request $request): View { return $this->directory($request); }

    private function directory(Request $request, ?string $fixedCycle = null, ?CmsPageRevision $selected = null, bool $preview = false): View
    {
        $q = $this->query($request, 'q');
        $cycle = $fixedCycle ?? $this->query($request, 'cycle');
        if (! in_array($cycle, $this->content->cycles(), true)) { $cycle = ''; }
        $focal = $this->query($request, 'focal');
        $agency = $this->query($request, 'agency');
        $status = $this->query($request, 'status');
        $focals = $agencies = $statuses = [];
        foreach ($this->catalog->listPublished() as $p) {
            $focals = array_merge($focals, $p->focalAreas);
            $agencies = array_merge($agencies, $p->implementingAgencies);
            $statuses[] = $p->implementationStatus ?? 'Unavailable';
        }
        $choices = static function (array $items): array { $items = array_values(array_unique($items)); sort($items); return $items; };
        $projects = array_values(array_filter($this->catalog->listPublished($q === '' ? null : $q, $cycle === '' ? null : $cycle),
            static fn (PublicProjectData $p): bool => ($focal === '' || in_array($focal, $p->focalAreas, true))
                && ($agency === '' || in_array($agency, $p->implementingAgencies, true))
                && ($status === '' || ($p->implementationStatus ?? 'Unavailable') === $status)));
        $data = [
            'projects' => $projects, 'q' => $q, 'cycle' => $cycle, 'fixedCycle' => $fixedCycle,
            'cycles' => $this->content->cycles(), 'focal' => $focal, 'agency' => $agency, 'status' => $status,
            'focals' => $choices($focals), 'agencies' => $choices($agencies), 'statuses' => $choices($statuses),
        ];
        return $fixedCycle !== null ? $this->page('projects', $data)
            : $this->innerPage('projects', $data, $selected, $preview);
    }

    public function project(string $gefId): View
    {
        $project = $this->catalog->findPublishedByGefId($gefId);
        abort_if($project === null, 404);
        return $this->page('project', [
            'project' => $project,
            'progress' => $this->progress->latestForProject($gefId),
            'documents' => $this->documents->listPublicDocuments($gefId),
            'insights' => $this->insights->listPublicInsights($gefId),
        ]);
    }

    public function news(): View { return $this->newsView(); }

    private function newsView(?CmsPageRevision $selected = null, bool $preview = false): View
    {
        return $this->innerPage('news', ['articles' => $this->published->articles()], $selected, $preview);
    }

    public function article(string $slug): View
    {
        foreach ($this->published->articles() as $article) {
            if ($article['slug'] === $slug) { return $this->page('article', ['article' => $article]); }
        }
        abort(404);
    }

    public function gallery(): View { return $this->innerPage('gallery'); }

    public function documents(Request $request): View { return $this->documentsView($request); }

    private function documentsView(Request $request, ?CmsPageRevision $selected = null, bool $preview = false): View
    {
        $q = $this->query($request, 'q');
        $documents = array_values(array_filter($this->documents->listPublicDocuments(),
            static fn ($d): bool => $q === '' || stripos($d->title.' '.$d->category, $q) !== false));
        return $this->innerPage('documents', ['documents' => $documents, 'q' => $q], $selected, $preview);
    }

    public function community(): View { return $this->innerPage('community'); }
    public function contact(): View { return $this->editorialPage('contact'); }
    public function sitemap(): View { return $this->page('sitemap',['publishedPages'=>$this->published->pages()]); }
    public function help(): View { return $this->editorialPage('help'); }

    public function search(Request $request): View
    {
        $q = $this->query($request, 'q');
        $results = [];
        if ($q !== '') {
            foreach ($this->catalog->listPublished($q) as $p) {
                $results[] = ['title' => $p->title, 'type' => 'Project', 'url' => route('gef.portal.projects.show', $p->gefId), 'description' => $p->description];
            }
            foreach ($this->published->articles() as $a) {
                if (stripos($a['title'].' '.$a['summary'].' '.strip_tags($a['body']), $q) !== false) {
                    $results[] = ['title' => $a['title'], 'type' => 'News', 'url' => route('gef.portal.news.show', $a['slug']), 'description' => $a['summary']];
                }
            }
            foreach ($this->documents->listPublicDocuments() as $d) {
                if (stripos($d->title.' '.$d->category, $q) !== false) {
                    $results[] = ['title' => $d->title, 'type' => 'Document', 'url' => route('gef.portal.documents', ['q' => $d->title]), 'description' => $d->category];
                }
            }
            foreach ($this->published->pages() as $slug => $revision) {
                if (stripos($revision->title.' '.$revision->summary.' '.strip_tags($revision->body), $q) !== false) {
                    $results[] = ['title'=>$revision->title,'type'=>'Page','url'=>$this->published->pageUrl($slug),'description'=>$revision->summary ?? ''];
                }
            }
            foreach ($this->content->navigation() as $label => $name) {
                if (stripos($label, $q) !== false) {
                    $results[] = ['title' => $label, 'type' => 'Page', 'url' => route('gef.portal.'.$name), 'description' => 'Public portal section'];
                }
            }
        }
        return $this->page('search', compact('q', 'results'));
    }
}
