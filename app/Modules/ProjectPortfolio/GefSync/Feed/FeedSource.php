<?php

namespace App\Modules\ProjectPortfolio\GefSync\Feed;

use InvalidArgumentException;

/** One of GEF's files: GEF's own address and IATI's cached copy of it. */
final readonly class FeedSource
{
    public function __construct(
        /** A short name for the file, such as "kenya". */
        public string $key,
        public string $url,
        public string $fallbackUrl,
    ) {
        if (preg_match('/^[a-z][a-z0-9_-]{0,31}$/', $key) !== 1) {
            throw new InvalidArgumentException("\"{$key}\" is not a valid feed name: use up to 32 lower-case letters, digits, - and _.");
        }

        foreach ([$url, $fallbackUrl] as $address) {
            if (parse_url($address, PHP_URL_SCHEME) !== 'https' || ! is_string(parse_url($address, PHP_URL_HOST))) {
                throw new InvalidArgumentException("The {$key} feed's addresses must both be https URLs.");
            }
        }
    }
}
