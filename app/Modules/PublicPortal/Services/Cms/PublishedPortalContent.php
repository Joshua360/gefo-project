<?php
namespace App\Modules\PublicPortal\Services\Cms;

use App\Modules\PublicPortal\Models\Cms\{CmsPage,CmsArticle,CmsBanner,CmsMenu,CmsSetting};
use App\Modules\PublicPortal\Services\PresentationContent;
use Illuminate\Support\Facades\Schema;

/** Public read boundary. Never consult latestRevision or draft fields. */
final class PublishedPortalContent
{
    private array $cache = [];

    public function __construct(private PresentationContent $fixtures) {}

    public function pages(): array
    {
        return $this->cache['pages'] ??= Schema::hasTable('cms_pages')
            ? CmsPage::query()->published()->with('publishedRevision')->get()->filter(fn ($p)=>$p->publishedRevision !== null)->mapWithKeys(fn ($p)=>[$p->slug=>$p->publishedRevision])->all()
            : [];
    }

    public function page(string $slug): mixed
    {
        if (isset($this->cache['pages'])) return $this->cache['pages'][$slug] ?? null;
        if (!Schema::hasTable('cms_pages')) return null;
        return CmsPage::query()->published()->where('slug',$slug)->with('publishedRevision')->first()?->publishedRevision;
    }

    public function pageUrl(string $slug): string
    {
        $known = ['home'=>'home', 'about'=>'about', 'cycles'=>'cycles.index', 'projects'=>'projects.index',
            'news'=>'news.index', 'gallery'=>'gallery', 'documents'=>'documents', 'community'=>'community',
            'contact'=>'contact', 'help'=>'help'];
        return isset($known[$slug]) ? route('gef.portal.'.$known[$slug])
            : route('gef.portal.pages.show',['slug'=>$slug]);
    }

    public function articles(): array
    {
        if (isset($this->cache['articles'])) return $this->cache['articles'];
        $articles = Schema::hasTable('cms_articles')
            ? CmsArticle::query()->published()->with('publishedRevision.category','publishedRevision.mediaAsset')->orderByDesc('published_at')->orderByDesc('id')->get()->filter(fn ($a)=>$a->publishedRevision !== null)->map(function ($a) {
                $r=$a->publishedRevision;
                return ['slug'=>$a->slug,'title'=>$r->title,'summary'=>$r->summary ?? '', 'category'=>$r->category?->name ?? 'News','body'=>$r->body,'body_format'=>$r->body_format,'media_asset_id'=>$r->media_asset_id,'image_alt'=>$r->media_image_alt ?? $r->mediaAsset?->alt_text,'published_at'=>$a->published_at->format('d M Y'),'fixture'=>false];
            })->values()->all() : [];
        return $this->cache['articles'] = $articles ?: array_map(fn ($a)=>$a+['fixture'=>true,'body_format'=>'plain','published_at'=>null],$this->fixtures->articles());
    }

    public function banners(): array
    {
        if (!Schema::hasTable('cms_banners')) return [];
        return CmsBanner::query()->published()->with('publishedRevision')->get()->filter(fn ($b)=>$b->publishedRevision?->enabled && CmsBlockContent::imageUrl($b->publishedRevision->image_key)!==null)->sortBy([['publishedRevision.sort_order','asc'],['id','asc']])->map(fn ($b)=>$b->publishedRevision)->values()->all();
    }

    public function menu(string $location): ?array
    {
        if (array_key_exists('menu_'.$location,$this->cache)) return $this->cache['menu_'.$location];
        $menu = Schema::hasTable('cms_menus') ? CmsMenu::query()->published()->where('location',$location)->with('publishedRevision')->first() : null;
        if (!$menu?->publishedRevision) return $this->cache['menu_'.$location]=null;
        $links=[];
        foreach ($menu->publishedRevision->content['items'] ?? [] as $item) {
            if (!($item['enabled'] ?? false)) continue;
            if (($item['target'] ?? null) === 'page') {
                $slug = $item['page_slug'] ?? null;
                // Never expose draft-only, withdrawn or missing pages through navigation.
                $url = is_string($slug) && preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)
                    && !in_array($slug, ['home', 'help', 'about', 'cycles', 'projects', 'news', 'gallery', 'documents', 'community', 'contact'], true)
                    && $this->page($slug) !== null
                    ? $this->pageUrl($slug) : null;
            } else {
                $url = CmsSiteConfiguration::targetUrl($item['target'] ?? '', $item['external_url'] ?? null);
            }
            if ($url!==null) $links[]=['label'=>$item['label'],'url'=>$url,'new_tab'=>(bool)($item['new_tab'] ?? false)];
        }
        return $this->cache['menu_'.$location]=$links;
    }

    public function settings(): array
    {
        if (isset($this->cache['settings'])) return $this->cache['settings'];
        $setting=Schema::hasTable('cms_settings') ? CmsSetting::query()->published()->where('key','site')->with('publishedRevision')->first() : null;
        return $this->cache['settings']=$setting?->publishedRevision?->content ?? [];
    }
}
