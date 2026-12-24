<?php

use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Providers\ProjectPortfolioServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

/*
| The public pages Joshua agreed we wire to the search and export contracts:
| the projects and cycle pages, the header search and the CSV download.
*/

uses(RefreshDatabase::class);

function searchPagesUseTheDatabase(): void
{
    config(['gef_portfolio.public_data_source' => 'database']);
    (new ProjectPortfolioServiceProvider(app()))->register();
}

beforeEach(function () {
    $this->gef5 = Cycle::factory()->create(['code' => 'GEF-5', 'name' => 'GEF-5', 'starts_on' => '2010-07-01', 'ends_on' => '2014-06-30']);
    $undp = Agency::factory()->create(['code' => 'UNDP', 'name' => 'United Nations Development Programme']);
    $unep = Agency::factory()->create(['code' => 'UNEP', 'name' => 'United Nations Environment Programme']);

    $this->wetland = Project::factory()->published()->for($this->gef5)->implementedBy($undp)
        ->create(['gef_title' => 'Wetland conservation in the Tana delta', 'gef_focal_areas' => []]);
    $this->rangeland = Project::factory()->published()->implementedBy($unep)
        ->create(['gef_title' => 'Rangeland restoration in Laikipia', 'gef_focal_areas' => []]);
    $this->draft = Project::factory()->for($this->gef5)->implementedBy($undp)
        ->create(['gef_title' => 'Draft dryland project', 'gef_focal_areas' => []]);
});

it('filters the projects page by agency short name and links the download to the same list', function () {
    searchPagesUseTheDatabase();

    $this->get('/portal/projects?agency=UNDP')->assertOk()
        ->assertSee('Wetland conservation in the Tana delta')
        ->assertDontSee('Rangeland restoration in Laikipia')
        ->assertDontSee('Draft dryland project')
        ->assertSee('United Nations Development Programme (1)')
        ->assertSee(route('gef.portal.projects.export', ['agency' => 'UNDP']))
        ->assertSee('Download this project as CSV');
});

it('finds other forms of a word on the projects page and in the header search', function () {
    searchPagesUseTheDatabase();

    $this->get('/portal/projects?q=wetlands')->assertOk()
        ->assertSee('Wetland conservation in the Tana delta')
        ->assertDontSee('Rangeland restoration in Laikipia');
    $this->get('/portal/search?q=restoring')->assertOk()
        ->assertSee('Rangeland restoration in Laikipia')
        ->assertDontSee('Wetland conservation in the Tana delta');
});

it('downloads the listed projects as a CSV file', function () {
    searchPagesUseTheDatabase();
    $this->travelTo(Carbon::parse('2026-12-24 08:00', 'Africa/Nairobi'));

    $response = $this->get('/portal/projects/export?agency=UNDP')->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertHeader('Content-Disposition', 'attachment; filename=gef-kenya-projects-2026-12-24.csv')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    $csv = $response->streamedContent();

    expect($csv)->toContain('Wetland conservation in the Tana delta')
        ->toContain(route('gef.portal.projects.show', $this->wetland->gef_project_id))
        ->not->toContain('Rangeland restoration in Laikipia')
        ->not->toContain('Draft dryland project');
});

it('keeps a cycle page in its cycle, download included', function () {
    searchPagesUseTheDatabase();

    $this->get('/portal/cycles/GEF-5')->assertOk()
        ->assertSee('Wetland conservation in the Tana delta')
        ->assertDontSee('Rangeland restoration in Laikipia')
        ->assertSee(route('gef.portal.projects.export', ['cycle' => 'GEF-5']));
});

it('shows every project for an unknown cycle in the query string, as before', function () {
    searchPagesUseTheDatabase();

    $this->get('/portal/projects?cycle=GEF-0')->assertOk()
        ->assertSee('Wetland conservation in the Tana delta')
        ->assertSee('Rangeland restoration in Laikipia');
});

it('hides a filter that has no choices, and the download when nothing matches', function () {
    searchPagesUseTheDatabase();

    $this->get('/portal/projects')->assertOk()
        ->assertSee('name="agency"', false)
        ->assertDontSee('name="focal"', false);
    $this->get('/portal/projects?q=nothing+matches+this')->assertOk()
        ->assertDontSee('as CSV');
});

it('ignores query-string values that are not text', function () {
    searchPagesUseTheDatabase();

    $this->get('/portal/projects?q[]=x&cycle[]=y&agency[]=z&focal[x]=1')->assertOk()
        ->assertSee('Wetland conservation in the Tana delta');
    $this->get('/portal/projects/export?q[]=x&agency[]=z')->assertOk();
    $this->get('/portal/search?q[]=x')->assertOk();
});

it('downloads the sample projects where the sample data is bound', function () {
    $csv = $this->get('/portal/projects/export')->assertOk()->streamedContent();

    expect($csv)->toContain('DEMO-001')->not->toContain('Wetland conservation in the Tana delta');
});

it('allows each visitor 30 downloads a minute', function () {
    for ($download = 1; $download <= 30; $download++) {
        $this->get('/portal/projects/export')->assertOk();
    }

    $this->get('/portal/projects/export')->assertTooManyRequests();
    $this->get('/portal/projects')->assertOk();
});
