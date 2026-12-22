<?php

use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('seeds the pilot phase and GEF-1 to GEF-9, each over four GEF financial years', function () {
    $this->seed(ReferenceDataSeeder::class);

    $cycles = Cycle::query()->orderBy('starts_on')->get();

    expect($cycles->pluck('code')->all())->toBe(['PILOT', 'GEF-1', 'GEF-2', 'GEF-3', 'GEF-4', 'GEF-5', 'GEF-6', 'GEF-7', 'GEF-8', 'GEF-9'])
        ->and($cycles->firstWhere('code', 'GEF-8')->starts_on->toDateString())->toBe('2022-07-01')
        ->and($cycles->firstWhere('code', 'GEF-8')->ends_on->toDateString())->toBe('2026-06-30')
        ->and($cycles->firstWhere('code', 'GEF-9')->starts_on->toDateString())->toBe('2026-07-01');

    // Each cycle starts the day after the previous one ends.
    foreach ($cycles->sliding(2) as $pair) {
        [$previous, $next] = $pair->values()->all();
        expect($next->starts_on->toDateString())->toBe($previous->ends_on->addDay()->toDateString());
    }
});

it('seeds the 18 GEF agencies', function () {
    $this->seed(ReferenceDataSeeder::class);

    expect(Agency::query()->where('is_gef_agency', true)->count())->toBe(18)
        ->and(Agency::query()->where('code', 'UNDP')->value('name'))->toBe('United Nations Development Programme');
});

it('can run again without duplicating anything', function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->seed(ReferenceDataSeeder::class);

    expect(Cycle::query()->count())->toBe(10)
        ->and(Agency::query()->count())->toBe(18)
        ->and(Role::query()->count())->toBe(5);
});
