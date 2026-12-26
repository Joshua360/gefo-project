<?php

namespace App\Modules\ProjectPortfolio\GefSync;

use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportSource;
use App\Modules\ProjectPortfolio\GefSync\Feed\FeedSource;
use DateTimeZone;
use InvalidArgumentException;

/** The GEF sync's settings from config/gef_sync.php, checked once. */
final readonly class GefSyncSettings
{
    /**
     * @param  list<FeedSource>  $feeds
     * @param  list<string>  $alertEmails
     */
    public function __construct(
        public array $feeds,
        public DatabaseExportSource $databaseExport,
        public string $country,
        public string $identifierPrefix,
        public int $maxFileBytes,
        public int $timeoutSeconds,
        public float $reviewGrantChangePercent,
        public int $maxProjectsLeavingPerRun,
        public string $nightlyAt = '02:00',
        public string $timezone = 'Africa/Nairobi',
        public int $manualCooldownMinutes = 15,
        public int $lockWaitSeconds = 300,
        public int $jobTimeoutSeconds = 1800,
        public int $staleDataDays = 30,
        public array $alertEmails = [],
    ) {
        if ($feeds === []) {
            throw new InvalidArgumentException('gef_sync.feeds must list at least one file.');
        }

        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            throw new InvalidArgumentException('gef_sync.country must be a two-letter country code, such as KE.');
        }

        if ($identifierPrefix === '') {
            throw new InvalidArgumentException('gef_sync.identifier_prefix must not be empty.');
        }

        if ($maxFileBytes < 1 || $timeoutSeconds < 1 || $maxProjectsLeavingPerRun < 0 || $reviewGrantChangePercent < 0) {
            throw new InvalidArgumentException('gef_sync limits must be positive numbers.');
        }

        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $nightlyAt) !== 1) {
            throw new InvalidArgumentException('gef_sync.nightly_at must be a time such as 02:00.');
        }

        if (! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidArgumentException('gef_sync.timezone must be a time zone such as Africa/Nairobi.');
        }

        if ($manualCooldownMinutes < 0 || $lockWaitSeconds < 0 || $staleDataDays < 1) {
            throw new InvalidArgumentException('gef_sync cooldown, wait and stale-data limits must be positive numbers.');
        }

        if (in_array(DatabaseExportSource::KEY, array_map(static fn (FeedSource $feed): string => $feed->key, $feeds), true)) {
            throw new InvalidArgumentException('gef_sync.feeds must not use the name "'.DatabaseExportSource::KEY.'": it is the project database export\'s.');
        }

        if ($jobTimeoutSeconds <= $lockWaitSeconds + 4 * count($feeds) * $timeoutSeconds + $databaseExport->timeLimitSeconds + $timeoutSeconds) {
            throw new InvalidArgumentException('gef_sync.job_timeout_seconds must be longer than lock_wait_seconds, plus four downloads of each IATI file at timeout_seconds, plus the database export\'s time limit and one more download.');
        }

        foreach ($alertEmails as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException('gef_sync.alert_emails must hold only email addresses (GEF_SYNC_ALERT_EMAILS).');
            }
        }
    }

    /** @param  array<string, mixed>  $config */
    public static function fromConfig(array $config): self
    {
        $feeds = [];

        foreach ((array) ($config['feeds'] ?? []) as $key => $feed) {
            $feeds[] = new FeedSource(
                key: (string) $key,
                url: (string) ($feed['url'] ?? ''),
                fallbackUrl: (string) ($feed['fallback_url'] ?? ''),
            );
        }

        return new self(
            feeds: $feeds,
            databaseExport: DatabaseExportSource::fromConfig((array) ($config['database_export'] ?? [])),
            country: (string) ($config['country'] ?? ''),
            identifierPrefix: (string) ($config['identifier_prefix'] ?? ''),
            maxFileBytes: (int) ($config['max_file_bytes'] ?? 0),
            timeoutSeconds: (int) ($config['timeout_seconds'] ?? 0),
            reviewGrantChangePercent: (float) ($config['review_grant_change_percent'] ?? 0),
            maxProjectsLeavingPerRun: (int) ($config['max_projects_leaving_per_run'] ?? 0),
            nightlyAt: (string) ($config['nightly_at'] ?? ''),
            timezone: (string) ($config['timezone'] ?? ''),
            manualCooldownMinutes: (int) ($config['manual_cooldown_minutes'] ?? -1),
            lockWaitSeconds: (int) ($config['lock_wait_seconds'] ?? -1),
            jobTimeoutSeconds: (int) ($config['job_timeout_seconds'] ?? 0),
            staleDataDays: (int) ($config['stale_data_days'] ?? 0),
            alertEmails: array_values(array_map('strval', (array) ($config['alert_emails'] ?? []))),
        );
    }

    /** @return list<string> the IATI files' names */
    public function feedKeys(): array
    {
        return array_map(static fn (FeedSource $feed): string => $feed->key, $this->feeds);
    }

    /** @return list<string> every source a run reads: the IATI files, then the project database export */
    public function sourceKeys(): array
    {
        return [...$this->feedKeys(), DatabaseExportSource::KEY];
    }
}
