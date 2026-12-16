<?php

namespace Tests\Feature\PublicPortal;

use Tests\TestCase;
use App\Shared\Contracts\PublicProjectCatalog;
use App\Modules\PublicPortal\Services\FixturePublicProjectCatalog;

class PublicProjectCatalogTest extends TestCase
{
    public function test_catalogue_can_be_resolved(): void
    {
        $catalog = app(PublicProjectCatalog::class);

        $this->assertInstanceOf(
            PublicProjectCatalog::class,
            $catalog
        );
    }

    public function test_projects_can_be_listed(): void
    {
        $catalog = new FixturePublicProjectCatalog();

        $this->assertCount(
            3,
            $catalog->listPublished()
        );
    }

    public function test_projects_can_be_filtered_by_cycle(): void
    {
        $catalog = new FixturePublicProjectCatalog();

        $this->assertCount(
            2,
            $catalog->listPublished(cycle: 'GEF-8')
        );
    }

    public function test_projects_can_be_searched(): void
    {
        $catalog = new FixturePublicProjectCatalog();

        $this->assertCount(
            1,
            $catalog->listPublished(search: 'Climate')
        );
    }

    public function test_project_can_be_retrieved_by_gef_id(): void
    {
        $catalog = new FixturePublicProjectCatalog();

        $project = $catalog->findPublishedByGefId('DEMO-001');

        $this->assertNotNull($project);

        $this->assertSame('DEMO-001', $project->gefId);
    }

    public function test_unknown_project_returns_null(): void
    {
        $catalog = new FixturePublicProjectCatalog();

        $this->assertNull(
            $catalog->findPublishedByGefId('UNKNOWN')
        );
    }
}
