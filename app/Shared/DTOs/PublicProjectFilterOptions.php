<?php

namespace App\Shared\DTOs;

final readonly class PublicProjectFilterOptions
{
    /** The status filter's value for projects that have no status yet. */
    public const string NO_STATUS_VALUE = 'unavailable';

    /** What visitors see for projects that have no status yet. */
    public const string NO_STATUS_LABEL = 'Unavailable';

    /**
     * Only values that at least one published project has. Cycles are
     * oldest first; the other lists are sorted by label.
     *
     * @param  list<PublicFilterOption>  $cycles
     * @param  list<PublicFilterOption>  $focalAreas
     * @param  list<PublicFilterOption>  $agencies
     * @param  list<PublicFilterOption>  $statuses
     */
    public function __construct(
        public array $cycles,
        public array $focalAreas,
        public array $agencies,
        public array $statuses,
    ) {}
}
