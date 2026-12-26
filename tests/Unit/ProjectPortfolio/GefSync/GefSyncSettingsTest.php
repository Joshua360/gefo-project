<?php

use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportSource;
use App\Modules\ProjectPortfolio\GefSync\Feed\FeedSource;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;

$settings = static fn (array $changes = []): GefSyncSettings => new GefSyncSettings(...[
    'feeds' => [
        new FeedSource('kenya', 'https://gef.example/KE.xml', 'https://iati.example/gef-ke.xml'),
        new FeedSource('regional', 'https://gef.example/Regional.xml', 'https://iati.example/gef-regional.xml'),
    ],
    'databaseExport' => new DatabaseExportSource('https://gef.example/database/export?page&_format=csv', 'Kenya', 300, 600, 1000),
    'country' => 'KE',
    'identifierPrefix' => 'XI-BRIDGE-6385676864-',
    'maxFileBytes' => 1024,
    'timeoutSeconds' => 60,
    'reviewGrantChangePercent' => 0,
    'maxProjectsLeavingPerRun' => 5,
    ...$changes,
]);

it('accepts the shipped defaults', function () use ($settings) {
    $checked = $settings();

    expect($checked->nightlyAt)->toBe('02:00')
        ->and($checked->timezone)->toBe('Africa/Nairobi')
        ->and($checked->manualCooldownMinutes)->toBe(15)
        ->and($checked->jobTimeoutSeconds)->toBe(1800)
        ->and($checked->feedKeys())->toBe(['kenya', 'regional'])
        ->and($checked->sourceKeys())->toBe(['kenya', 'regional', 'database']);
});

it('refuses settings the scheduler or the queue could not use', function (array $changes, string $message) use ($settings) {
    expect(fn () => $settings($changes))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a time that does not exist' => [['nightlyAt' => '24:00'], 'gef_sync.nightly_at must be a time'],
    'an unknown time zone' => [['timezone' => 'Africa/Atlantis'], 'gef_sync.timezone must be a time zone'],
    'a negative cooldown' => [['manualCooldownMinutes' => -1], 'gef_sync cooldown, wait and stale-data limits'],
    'a job timeout shorter than the work' => [['jobTimeoutSeconds' => 700], 'gef_sync.job_timeout_seconds must be longer'],
    // 300 s waiting, 4 × 2 IATI downloads of 60 s, then the export's 600 s and one more download.
    'a job timeout that leaves out the export' => [['jobTimeoutSeconds' => 1440], 'gef_sync.job_timeout_seconds must be longer'],
    'an IATI file named like the export' => [['feeds' => [new FeedSource('database', 'https://gef.example/KE.xml', 'https://iati.example/gef-ke.xml')]], 'must not use the name "database"'],
    'an alert address that is not one' => [['alertEmails' => ['ops@example.org', 'not an address']], 'gef_sync.alert_emails must hold only email addresses'],
]);

it('reads the export’s settings from config', function () {
    $source = DatabaseExportSource::fromConfig([
        'url' => 'https://www.thegef.org/projects-operations/database/export?page&_format=csv',
        'country_name' => 'Côte d’Ivoire',
        'max_steps' => '300',
        'time_limit_seconds' => 600,
        'step_pause_milliseconds' => 0,
    ]);

    expect($source->host())->toBe('www.thegef.org')
        ->and($source->countryName)->toBe('Côte d’Ivoire')
        ->and($source->maxSteps)->toBe(300)
        ->and($source->stepPauseMilliseconds)->toBe(0);
});

it('refuses export settings the run could not use safely', function (array $changes, string $message) {
    expect(fn () => DatabaseExportSource::fromConfig([
        'url' => 'https://www.thegef.org/projects-operations/database/export?page&_format=csv',
        'country_name' => 'Kenya',
        'max_steps' => 300,
        'time_limit_seconds' => 600,
        'step_pause_milliseconds' => 1000,
        ...$changes,
    ]))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no address' => [['url' => null], 'gef_sync.database_export.url must be an https URL.'],
    'an address without https' => [['url' => 'http://www.thegef.org/projects-operations/database/export'], 'must be an https URL'],
    'an address without a host' => [['url' => 'https:///database/export'], 'must be an https URL'],
    'no country' => [['country_name' => ''], 'gef_sync.database_export.country_name must be a country name'],
    'a pattern for a country' => [['country_name' => 'Kenya|Uganda'], 'must be a country name'],
    'no step limit' => [['max_steps' => 0], 'gef_sync.database_export limits must be positive numbers'],
    'no time limit' => [['time_limit_seconds' => 0], 'limits must be positive numbers'],
    'no pause setting' => [['step_pause_milliseconds' => null], 'limits must be positive numbers'],
    'a pause over 10 seconds' => [['step_pause_milliseconds' => 10_001], 'with a pause of at most 10 seconds'],
]);
