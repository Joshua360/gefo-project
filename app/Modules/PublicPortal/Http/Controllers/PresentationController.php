<?php

namespace App\Modules\PublicPortal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PublicPortal\Services\PresentationContent;
use App\Modules\PublicPortal\Services\Cms\PublishedPortalContent;
use App\Shared\Contracts\PortfolioSummary;
use App\Shared\Contracts\PublicCycleCatalog;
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
        private PublicCycleCatalog $cycleCatalog,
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
        return $this->page('home', [
            'summary' => $this->summary->getSummary(),
            'projects' => array_slice($this->catalog->listPublished(), 0, 3),
            'articles' => array_slice($this->published->articles(), 0, 3),
            'banners' => $this->published->banners(),
            'cmsPage' => $this->published->page('home'),
            'blockProjects' => array_slice($this->catalog->listPublished(), 0, 6),
        ]);
    }

    public function about(): View { return $this->editorialPage('about'); }

    private function editorialPage(string $slug): View
    {
        $revision = $this->published->page($slug);
        if ($revision === null) {
            abort_unless(in_array($slug,['about','contact','help'],true),404);
            return $this->page($slug);
        }
        return $this->page('cms-page', ['cmsPage'=>$revision,'pageSlug'=>$slug,'blockProjects'=>array_slice($this->catalog->listPublished(),0,6)]);
    }

    public function customPage(string $slug): View
    {
        // Canonical URLs remain /portal, /portal/about, /portal/contact and /portal/help.
        abort_if(in_array($slug,['home','about','contact','help'],true),404);
        return $this->editorialPage($slug);
    }

    public function cycles(): View
    {
        $counts = array_count_values(array_map(static fn (PublicProjectData $p): string => $p->cycle, $this->catalog->listPublished()));
        return $this->page('cycles', ['cycles' => $this->cycleCatalog->listCycles(), 'counts' => $counts]);
    }

    public function cycle(Request $request, string $cycle): View
    {
        return $this->directory($request, $cycle);
    }

    public function projects(Request $request): View { return $this->directory($request); }

    private function directory(Request $request, ?string $fixedCycle = null): View
    {
        $q = $this->query($request, 'q');
        $cycles = $this->cycleCatalog->listCycles();
        $cycleNames = array_column($cycles, 'name', 'code');
        abort_if($fixedCycle !== null && ! array_key_exists($fixedCycle, $cycleNames), 404);
        $cycle = $fixedCycle ?? $this->query($request, 'cycle');
        if (! array_key_exists($cycle, $cycleNames)) { $cycle = ''; }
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
        return $this->page('projects', [
            'projects' => $projects, 'q' => $q, 'cycle' => $cycle, 'fixedCycle' => $fixedCycle,
            'fixedCycleName' => $fixedCycle === null ? null : $cycleNames[$fixedCycle],
            'cycles' => $cycles, 'focal' => $focal, 'agency' => $agency, 'status' => $status,
            'focals' => $choices($focals), 'agencies' => $choices($agencies), 'statuses' => $choices($statuses),
        ]);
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

    public function news(): View { return $this->page('news', ['articles' => $this->published->articles()]); }

    public function article(string $slug): View
    {
        foreach ($this->published->articles() as $article) {
            if ($article['slug'] === $slug) { return $this->page('article', ['article' => $article]); }
        }
        abort(404);
    }

    public function gallery(): View { return $this->page('gallery'); }

    public function documents(Request $request): View
    {
        $q = $this->query($request, 'q');
        $documents = array_values(array_filter($this->documents->listPublicDocuments(),
            static fn ($d): bool => $q === '' || stripos($d->title.' '.$d->category, $q) !== false));
        return $this->page('documents', ['documents' => $documents, 'q' => $q]);
    }

    public function community(): View { return $this->page('community'); }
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
