<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use InvalidArgumentException;

/** Where the public pages get project data from. */
enum PublicDataSource: string
{
    case Database = 'database';
    case Fixtures = 'fixtures';

    /**
     * @param  mixed  $configured  config('gef_portfolio.public_data_source')
     * @param  bool  $fixturesAvailable  whether Joshua's sample data is bound here
     */
    public static function resolve(mixed $configured, bool $fixturesAvailable): self
    {
        if ($configured === null || $configured === '') {
            return $fixturesAvailable ? self::Fixtures : self::Database;
        }

        $source = is_string($configured) ? self::tryFrom($configured) : null;

        if ($source === null) {
            throw new InvalidArgumentException('GEF_PUBLIC_DATA_SOURCE must be "database" or "fixtures", or unset.');
        }

        if ($source === self::Fixtures && ! $fixturesAvailable) {
            throw new InvalidArgumentException('GEF_PUBLIC_DATA_SOURCE=fixtures needs the sample data, which is only available in local, testing or with GEF_PREVIEW_MODE=true.');
        }

        return $source;
    }
}
