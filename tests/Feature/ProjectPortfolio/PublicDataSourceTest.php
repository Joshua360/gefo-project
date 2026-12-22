<?php

use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Providers\ProjectPortfolioServiceProvider;
use App\Modules\ProjectPortfolio\PublicData\EloquentPortfolioSummary;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectCatalog;
use App\Modules\ProjectPortfolio\PublicData\NoPublicDocuments;
use App\Modules\ProjectPortfolio\PublicData\NoPublicInsights;
use App\Modules\ProjectPortfolio\PublicData\NoPublishedProgress;
use App\Modules\ProjectPortfolio\PublicData\PublicDataSource;
use App\Modules\PublicPortal\Services\FixturePublicProjectCatalog;
use App\Shared\Contracts\PortfolioSummary;
use App\Shared\Contracts\PublicDocumentCatalog;
use App\Shared\Contracts\PublicInsightsService;
use App\Shared\Contracts\PublicProjectCatalog;
use App\Shared\Contracts\PublicProjectProgress;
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
    expect(app(PublicProjectCatalog::class))->toBeInstanceOf(FixturePublicProjectCatalog::class);
});

it('binds the database versions of every public data interface', function () {
    usePublicDataSource('database');

    expect(app(PublicProjectCatalog::class))->toBeInstanceOf(EloquentPublicProjectCatalog::class)
        ->and(app(PortfolioSummary::class))->toBeInstanceOf(EloquentPortfolioSummary::class)
        ->and(app(PublicProjectProgress::class))->toBeInstanceOf(NoPublishedProgress::class)
        ->and(app(PublicDocumentCatalog::class))->toBeInstanceOf(NoPublicDocuments::class)
        ->and(app(PublicInsightsService::class))->toBeInstanceOf(NoPublicInsights::class);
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
