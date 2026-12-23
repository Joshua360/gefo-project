<?php

namespace App\Modules\ProjectPortfolio\GefSync;

use App\Modules\ProjectPortfolio\GefSync\Feed\FeedSource;
use InvalidArgumentException;

/** The GEF sync's settings from config/gef_sync.php, checked once. */
final readonly class GefSyncSettings
{
    /**
     * @param  list<FeedSource>  $feeds
     */
    public function __construct(
        public array $feeds,
        public string $country,
        public string $identifierPrefix,
        public int $maxFileBytes,
        public int $timeoutSeconds,
        public float $reviewGrantChangePercent,
        public int $maxProjectsLeavingPerRun,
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
            country: (string) ($config['country'] ?? ''),
            identifierPrefix: (string) ($config['identifier_prefix'] ?? ''),
            maxFileBytes: (int) ($config['max_file_bytes'] ?? 0),
            timeoutSeconds: (int) ($config['timeout_seconds'] ?? 0),
            reviewGrantChangePercent: (float) ($config['review_grant_change_percent'] ?? 0),
            maxProjectsLeavingPerRun: (int) ($config['max_projects_leaving_per_run'] ?? 0),
        );
    }
}
