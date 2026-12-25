<?php

use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Providers\ProjectPortfolioServiceProvider;
use App\Modules\ProjectPortfolio\PublicData\CsvPublicProjectExport;
use App\Modules\ProjectPortfolio\PublicData\EloquentPortfolioSummary;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicCycleCatalog;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectCatalog;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectProgress;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectSearch;
use App\Modules\ProjectPortfolio\PublicData\InMemoryPublicProjectSearch;
use App\Modules\ProjectPortfolio\PublicData\NoPublicDocuments;
use App\Modules\ProjectPortfolio\PublicData\NoPublicInsights;
use App\Modules\ProjectPortfolio\PublicData\PublicDataSource;
use App\Modules\PublicPortal\Services\FixturePublicData;
use App\Modules\PublicPortal\Services\FixturePublicProjectCatalog;
use App\Shared\Contracts\PortfolioSummary;
use App\Shared\Contracts\PublicCycleCatalog;
use App\Shared\Contracts\PublicDocumentCatalog;
use App\Shared\Contracts\PublicInsightsService;
use App\Shared\Contracts\PublicProjectCatalog;
use App\Shared\Contracts\PublicProjectExport;
use App\Shared\Contracts\PublicProjectProgress;
use App\Shared\Contracts\PublicProjectSearch;
use Database\Seeders\CycleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function usePublicDataSource(string $source): void
{
    config(['gef_portfolio.public_data_source' => $source]);
    (new ProjectPortfolioServiceProvider(app()))->register();
}

it('chooses the sample data where it exists and the database everywhere else', function () {
    expect(PublicDataSource::resolve(null, fixturesAvailable: true))->toBe(PublicDataSource::Fixtures)
        ->and(PublicDataSource::resolve('', fixturesAvailable: true))->toBe(PublicDataSource::Fixtures)
        ->and(PublicDataSource::resolve(null, fixturesAvailable: false))->toBe(PublicDataSource::Database)
        ->and(PublicDataSource::resolve('database', fixturesAvailable: true))->toBe(PublicDataSource::Database);
});

it('refuses a setting it cannot honour', function (mixed $configured, bool $fixturesAvailable) {
    PublicDataSource::resolve($configured, $fixturesAvailable);
})->with([
    'a misspelt source' => ['databse', true],
    'sample data in production' => ['fixtures', false],
])->throws(InvalidArgumentException::class);

it('keeps the sample data in tests unless told otherwise', function () {
    expect(app(PublicProjectCatalog::class))->toBeInstanceOf(FixturePublicProjectCatalog::class)
        ->and(app(PublicCycleCatalog::class))->toBeInstanceOf(FixturePublicData::class)
        ->and(app(PublicProjectSearch::class))->toBeInstanceOf(InMemoryPublicProjectSearch::class)
        ->and(app(PublicProjectExport::class))->toBeInstanceOf(CsvPublicProjectExport::class);
});

it('binds the database versions of every public data interface', function () {
    usePublicDataSource('database');

    expect(app(PublicProjectCatalog::class))->toBeInstanceOf(EloquentPublicProjectCatalog::class)
        ->and(app(PortfolioSummary::class))->toBeInstanceOf(EloquentPortfolioSummary::class)
        ->and(app(PublicCycleCatalog::class))->toBeInstanceOf(EloquentPublicCycleCatalog::class)
        ->and(app(PublicProjectProgress::class))->toBeInstanceOf(EloquentPublicProjectProgress::class)
        ->and(app(PublicDocumentCatalog::class))->toBeInstanceOf(NoPublicDocuments::class)
        ->and(app(PublicInsightsService::class))->toBeInstanceOf(NoPublicInsights::class)
        ->and(app(PublicProjectSearch::class))->toBeInstanceOf(EloquentPublicProjectSearch::class)
        ->and(app(PublicProjectExport::class))->toBeInstanceOf(CsvPublicProjectExport::class);
});

it('serves the public pages from the database', function () {
    usePublicDataSource('database');
    $project = Project::factory()->published()
        ->for(Cycle::factory()->create(['code' => 'GEF-8']))
        ->create(['gef_title' => 'Mangrove restoration in Lamu']);
    $draft = Project::factory()->create(['gef_title' => 'Draft dryland project']);

    $this->get('/portal')->assertOk()->assertSee('Mangrove restoration in Lamu');
    $this->get('/portal/projects')->assertOk()->assertSee('Mangrove restoration in Lamu')->assertDontSee('Draft dryland project');
    $this->get('/portal/projects/'.$project->gef_project_id)->assertOk()->assertSee('Mangrove restoration in Lamu');
    $this->get('/portal/projects/'.$draft->gef_project_id)->assertNotFound();
});

it('serves the public pages before any project is published', function () {
    usePublicDataSource('database');

    $this->get('/portal')->assertOk();
    $this->get('/portal/projects')->assertOk();
    $this->get('/portal/documents')->assertOk();
});

it('serves every cycle in the database on the cycle pages', function () {
    usePublicDataSource('database');
    $this->seed(CycleSeeder::class);
    Project::factory()->published()
        ->for(Cycle::query()->where('code', 'GEF-9')->sole())
        ->create(['gef_title' => 'Lake Victoria basin restoration']);

    $this->get('/portal/cycles')->assertOk()
        ->assertSee('Pilot phase')
        ->assertSee(route('gef.portal.cycles.show', 'PILOT'), false)
        ->assertSee(route('gef.portal.cycles.show', 'GEF-9'), false);
    $this->get('/portal/cycles/GEF-9')->assertOk()->assertSee('Lake Victoria basin restoration');
    $this->get('/portal/cycles/PILOT')->assertOk()->assertSee('Pilot phase projects')->assertDontSee('Lake Victoria basin restoration');
    $this->get('/portal/projects?cycle=GEF-9')->assertOk()->assertSee('Lake Victoria basin restoration');
    $this->get('/portal/cycles/GEF-10')->assertNotFound();
});

it('shows only the sample cycles while the sample data is bound', function () {
    $this->get('/portal/cycles')->assertOk()
        ->assertSee(route('gef.portal.cycles.show', 'GEF-8'), false)
        ->assertDontSee(route('gef.portal.cycles.show', 'GEF-9'), false);
    $this->get('/portal/cycles/GEF-8')->assertOk();
    $this->get('/portal/cycles/GEF-9')->assertNotFound();
    $this->get('/portal/cycles/gef-8')->assertNotFound();
});
