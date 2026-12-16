<?php

namespace Tests\Feature\PublicPortal;

use Tests\TestCase;

final class PublicPortalPresentationTest extends TestCase
{
    public function test_every_public_preview_route_renders(): void
    {
        $routes = [
            'home'=>[], 'about'=>[], 'cycles.index'=>[], 'cycles.show'=>['cycle'=>'GEF-8'],
            'projects.index'=>[], 'projects.show'=>['gefId'=>'DEMO-001'],
            'news.index'=>[], 'news.show'=>['slug'=>'portfolio-briefing-preview'],
            'gallery'=>[], 'documents'=>[], 'community'=>[], 'contact'=>[],
            'search'=>[], 'sitemap'=>[], 'help'=>[],
        ];
        foreach ($routes as $name => $parameters) {
            $this->get(route('gef.portal.'.$name, $parameters))->assertOk()
                ->assertSee('DEVELOPMENT PREVIEW')
                ->assertHeader('X-Robots-Tag','noindex, nofollow');
        }
    }

    public function test_project_directory_filters_by_cycle_and_search(): void
    {
        $this->get(route('gef.portal.projects.index', ['cycle'=>'GEF-8']))->assertOk()
            ->assertSee('Sustainable Landscape Restoration')->assertDontSee('Climate Resilience and Adaptation');
        $this->get(route('gef.portal.projects.index', ['q'=>'Climate']))->assertOk()
            ->assertSee('Climate Resilience and Adaptation')->assertDontSee('Sustainable Landscape Restoration');
    }

    public function test_project_detail_combines_approved_data_contracts(): void
    {
        $this->get(route('gef.portal.projects.show','DEMO-001'))->assertOk()
            ->assertSee('Sample project overview report')->assertSee('Example project insight')
            ->assertSee('Illustrative inception milestone');
    }

    public function test_unknown_project_and_article_return_not_found(): void
    {
        $this->get(route('gef.portal.projects.show','UNKNOWN'))->assertNotFound();
        $this->get(route('gef.portal.news.show','unknown'))->assertNotFound();
    }

    public function test_search_and_document_filter(): void
    {
        $this->get(route('gef.portal.search',['q'=>'Climate']))->assertOk()->assertSee('Climate Resilience and Adaptation');
        $this->get(route('gef.portal.documents',['q'=>'briefing']))->assertOk()
            ->assertSee('Sample portfolio briefing')->assertDontSee('Sample project overview report');
    }

    public function test_preview_middleware_denies_production_even_if_routes_are_cached(): void
    {
        $this->app->instance('env', 'production');
        $this->get('/portal')->assertNotFound();
    }
}
