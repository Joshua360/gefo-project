<?php

namespace App\Shared\DTOs;

/**
 * The home page's headline figures, from published projects only.
 *
 * Since step 3e (J2, D21) the figures count Kenya's money once:
 * - $projectCount counts the projects Kenya has alone (national), and
 *   $regionalProjectCount those it shares with other countries (regional
 *   and global). Together they are every published project.
 * - $gefGrantUsd and $coFinancingUsd add up a national project's amounts in
 *   full, and a shared project's by the share GEF gives Kenya. A shared
 *   project without that share is left out, and so is a programme's (PFD)
 *   own grant, as its projects carry the money.
 * - A null amount is unavailable: a project the total counts has no figure.
 */
final readonly class PortfolioSummaryData
{
    public function __construct(
        public int $projectCount,
        public int $representedCycleCount,
        public ?string $gefGrantUsd,
        public ?string $coFinancingUsd,
        public ?string $sourceAsOf = null,
        public bool $isDemonstration = false,
        public int $regionalProjectCount = 0,
    ) {}
}
