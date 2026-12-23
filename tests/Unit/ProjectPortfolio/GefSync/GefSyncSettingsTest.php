<?php

use App\Modules\ProjectPortfolio\GefSync\Feed\FeedSource;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;

$settings = static fn (array $changes = []): GefSyncSettings => new GefSyncSettings(...[
    'feeds' => [
        new FeedSource('kenya', 'https://gef.example/KE.xml', 'https://iati.example/gef-ke.xml'),
        new FeedSource('regional', 'https://gef.example/Regional.xml', 'https://iati.example/gef-regional.xml'),
    ],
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
        ->and($checked->jobTimeoutSeconds)->toBe(900)
        ->and($checked->feedKeys())->toBe(['kenya', 'regional']);
});

it('refuses settings the scheduler or the queue could not use', function (array $changes, string $message) use ($settings) {
    expect(fn () => $settings($changes))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a time that does not exist' => [['nightlyAt' => '24:00'], 'gef_sync.nightly_at must be a time'],
    'an unknown time zone' => [['timezone' => 'Africa/Atlantis'], 'gef_sync.timezone must be a time zone'],
    'a negative cooldown' => [['manualCooldownMinutes' => -1], 'gef_sync cooldown, wait and stale-data limits'],
    'a job timeout shorter than the work' => [['jobTimeoutSeconds' => 700], 'gef_sync.job_timeout_seconds must be longer'],
    'an alert address that is not one' => [['alertEmails' => ['ops@example.org', 'not an address']], 'gef_sync.alert_emails must hold only email addresses'],
]);
