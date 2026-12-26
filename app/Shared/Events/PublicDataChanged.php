<?php

namespace App\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Agreed with Joshua (step 9, J3): what the public pages show for one
 * project changed. The project was published or taken off the site, or
 * data the public sees for a published project changed: a GEF sync, a
 * review decision, an approved correction or progress update.
 *
 * Sent once the change is saved, and never for a change that was undone.
 * One change may send it more than once. The public pages don't cache yet;
 * a cache added later would forget this project, and the lists and totals
 * it appears in.
 */
final readonly class PublicDataChanged implements ShouldDispatchAfterCommit
{
    /** @param  string  $gefId  the project's GEF ID, as PublicProjectData::$gefId */
    public function __construct(public string $gefId) {}
}
