<?php

namespace App\Modules\ProjectPortfolio\GefSync\Reconciliation;

use App\Modules\ProjectPortfolio\GefSync\Models\SyncRunFile;

/**
 * The portal's projects compared with GEF's feed, as the latest files a
 * successful run read.
 */
final readonly class Reconciliation
{
    /**
     * @param  array<string, SyncRunFile>  $files  the files compared, by feed
     * @param  list<ReconciledProject>  $notInFeed  in the portal but not in GEF's feed
     * @param  list<ReconciledProject>  $awaitingClerk  new in GEF's feed: drafts a clerk hasn't checked against the master list
     * @param  list<ReconciledProject>  $notInPortal  in GEF's feed but not in the portal: the sync skipped them, or they wait for GEF to approve their concept (G2)
     * @param  list<ReconciledProject>  $sourcesDiffer  in both of GEF's sources, which differ on the status or grant: the portal shows IATI's (G6)
     */
    public function __construct(
        public array $files,
        public int $inFeed,
        public int $matched,
        public array $notInFeed,
        public array $awaitingClerk,
        public array $notInPortal,
        public array $sourcesDiffer = [],
    ) {}

    /** @return list<string> */
    public function summary(): array
    {
        return [
            sprintf("Reconciliation: %d projects in GEF's feed, %d of them in the portal and checked.", $this->inFeed, $this->matched),
            sprintf("In the portal but not in GEF's feed: %d.", count($this->notInFeed)),
            sprintf('New in GEF\'s feed, waiting for a clerk to check them against the master list: %d.', count($this->awaitingClerk)),
            sprintf("In GEF's feed but not in the portal, because the sync skipped them or GEF hasn't approved their concept: %d.", count($this->notInPortal)),
            sprintf("Where GEF's IATI files and its project database differ on the status or grant, and the portal shows IATI's: %d.", count($this->sourcesDiffer)),
        ];
    }
}
