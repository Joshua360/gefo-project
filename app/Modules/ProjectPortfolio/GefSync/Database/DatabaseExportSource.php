<?php

namespace App\Modules\ProjectPortfolio\GefSync\Database;

use InvalidArgumentException;

/**
 * GEF's project database export at gef.org (D21): where its "Download CSV"
 * link starts, which country's projects to keep, and how long gef.org may
 * take to prepare the file.
 */
final readonly class DatabaseExportSource
{
    /** The export's name in a run's files and uploads, beside the IATI files' "kenya" and "regional". */
    public const string KEY = 'database';

    public function __construct(
        /** The "Download CSV" link on gef.org's project database page. */
        public string $url,
        /** The country's name as GEF's export lists it, such as "Kenya". */
        public string $countryName,
        /** The most pages the run follows while gef.org prepares the file. */
        public int $maxSteps,
        /** The longest the run waits for gef.org to prepare the file. */
        public int $timeLimitSeconds,
        /** The pause between progress pages, to spare gef.org's server. */
        public int $stepPauseMilliseconds,
    ) {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! is_string(parse_url($url, PHP_URL_HOST))) {
            throw new InvalidArgumentException('gef_sync.database_export.url must be an https URL.');
        }

        if (preg_match("/^\\p{Lu}[\\p{L} .'’()-]{1,63}$/u", $countryName) !== 1) {
            throw new InvalidArgumentException('gef_sync.database_export.country_name must be a country name as GEF writes it, such as Kenya.');
        }

        if ($maxSteps < 1 || $timeLimitSeconds < 1 || $stepPauseMilliseconds < 0 || $stepPauseMilliseconds > 10_000) {
            throw new InvalidArgumentException('gef_sync.database_export limits must be positive numbers, with a pause of at most 10 seconds.');
        }
    }

    /** @param  array<string, mixed>  $config */
    public static function fromConfig(array $config): self
    {
        return new self(
            url: (string) ($config['url'] ?? ''),
            countryName: (string) ($config['country_name'] ?? ''),
            maxSteps: (int) ($config['max_steps'] ?? 0),
            timeLimitSeconds: (int) ($config['time_limit_seconds'] ?? 0),
            stepPauseMilliseconds: (int) ($config['step_pause_milliseconds'] ?? -1),
        );
    }

    /** The only host the run talks to while it fetches the export. */
    public function host(): string
    {
        return (string) parse_url($this->url, PHP_URL_HOST);
    }
}
