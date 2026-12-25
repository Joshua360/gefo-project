<?php

namespace App\Modules\BusinessProcesses\Approvals;

use App\Models\User;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\ProjectPortfolio\Models\Project;

/**
 * One kind of thing that waits for an approver before the public sees it:
 * publishing a project (step 9a), a correction or a progress update (9b,
 * 9c), and later reports, documents and AI summaries. Approvals runs the
 * same workflow for every kind; each kind says what it sends, how it differs
 * from the public site, whether it still applies, and how to publish it.
 * A new kind is a new class tagged with ApprovalKinds::TAG in its module's
 * service provider, with no change to Approvals or its screen.
 *
 * Every kind belongs to a project, so who reaches an item is the project's
 * rule (Project::scopeVisibleTo). $subjectId names the thing within the
 * project, such as a report; null when the project itself is the subject.
 * One item of a kind can be active per project and subject.
 *
 * Approvals calls these inside its transaction with the project row locked,
 * so nothing changes the project between a check and the change.
 */
interface ApprovalKind
{
    /** Stored with each item, so never change it once items exist. Lowercase letters and underscores. */
    public function key(): string;

    /** What the inbox calls this kind, such as "Publish a project", for its filter. */
    public function label(): string;

    /**
     * What one item asks for, in a few words, such as "Correct Title, GEF
     * grant". Shown in the inbox and on the item.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function describe(array $snapshot, Project $project): string;

    /** What someone needs, on a project they reach, to send this kind for approval. */
    public function submitPermission(): Permission;

    /** Whether the sender must give a reason with it, as the item's note. */
    public function needsReason(): bool;

    /**
     * What the public would see if this were approved now, as plain values a
     * revision keeps unchanged. Kinds that send something staff wrote, such
     * as a correction, take it as $proposal and check it here; the others
     * ignore it.
     *
     * @param  array<string, mixed>  $proposal
     * @return array<string, mixed>
     *
     * @throws ApprovalRefused when the proposal isn't valid or changes nothing
     */
    public function snapshot(Project $project, ?int $subjectId, array $proposal): array;

    /**
     * The proposal a snapshot was made from, so a returned item can be
     * changed and sent again. Empty for kinds without one.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public function proposal(array $snapshot): array;

    /** Why it can't be sent for approval now, in a sentence; null when it can. */
    public function whyNotSubmittable(Project $project, ?int $subjectId): ?string;

    /**
     * Field by field: what the public site shows now, and what it would show
     * once the snapshot is approved.
     *
     * @param  array<string, mixed>  $snapshot
     * @return list<ApprovalField>
     */
    public function compare(array $snapshot, Project $project, ?int $subjectId): array;

    /**
     * Why the snapshot can't be approved as it is any more, in a sentence;
     * null when it can. Something that changed since it was sent means it
     * can only be returned.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function whyNotApprovable(array $snapshot, Project $project, ?int $subjectId): ?string;

    /**
     * What approving it does, in a sentence, such as "GEF 18 goes on the
     * public site." Shown before the approver confirms.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function whatApprovingDoes(array $snapshot, Project $project): string;

    /**
     * Publishes the approved snapshot. Called only after whyNotApprovable()
     * returned null, in the same transaction.
     *
     * @param  array<string, mixed>  $snapshot
     *
     * @throws ApprovalRefused when it can't be published after all; nothing is changed
     */
    public function publish(User $approver, ApprovalItem $item, array $snapshot, Project $project): void;
}
