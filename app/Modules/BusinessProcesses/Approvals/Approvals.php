<?php

namespace App\Modules\BusinessProcesses\Approvals;

use App\Models\User;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Enums\ApprovalStep;
use App\Modules\BusinessProcesses\Events\ApprovalStepTaken;
use App\Modules\BusinessProcesses\Models\ApprovalEvent;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\BusinessProcesses\Models\ApprovalRevision;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\ProjectPortfolio\Models\Project;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The approval workflow (step 9, F04; TOR M09-001 to M09-007). Anything the
 * public would see is sent here first, and an OFP approver approves it,
 * returns it with a reason, or rejects it with a reason (AP1). Nobody
 * approves what they sent (UJ6, FourEyesRule).
 *
 * Every step runs in one transaction: it locks the project, then the item;
 * checks the user may take the step and the item is where the step starts;
 * makes the change; and writes the item's history and the audit log. A
 * refusal (ApprovalRefused, AuthorizationException) changes nothing. Once
 * the step is saved, ApprovalStepTaken tells the right people (step 9d).
 */
final readonly class Approvals
{
    /** The longest note or reason anyone can give. */
    public const int MAX_TEXT_LENGTH = 1000;

    public function __construct(
        private Gate $gate,
        private AuditTrail $audit,
        private ApprovalKinds $kinds,
        private FourEyesRule $fourEyes,
        private Dispatcher $events,
    ) {}

    /**
     * Sends something for approval, with a copy of what the public would see.
     * $proposal is what the sender wrote, for kinds that take one.
     *
     * @param  array<string, mixed>  $proposal
     *
     * @throws AuthorizationException when the user may not send this kind for the project
     * @throws ApprovalRefused when it is waiting already, can't be sent now, the proposal isn't valid, or the note is missing or too long
     */
    public function submit(User $user, string $kindKey, Project $project, ?string $note = null, array $proposal = [], ?int $subjectId = null): ApprovalItem
    {
        $kind = $this->kinds->get($kindKey);
        $note = $this->noteFor($kind, $note);

        try {
            return DB::transaction(function () use ($user, $kind, $project, $note, $proposal, $subjectId): ApprovalItem {
                $project = $this->lockProject($project->getKey());
                $this->gate->forUser($user)->authorize('submit', [ApprovalItem::class, $kind, $project]);

                $waiting = ApprovalItem::query()
                    ->where('kind', $kind->key())
                    ->where('project_id', $project->getKey())
                    ->where('subject_id', $subjectId)
                    ->active()
                    ->first();

                if ($waiting !== null) {
                    throw new ApprovalRefused("It is in Approvals already, as item #{$waiting->id}. Nothing was changed.");
                }

                $this->refuseUnless($kind->whyNotSubmittable($project, $subjectId));
                $snapshot = $kind->snapshot($project, $subjectId, $proposal);

                $item = new ApprovalItem;
                $item->forceFill([
                    'kind' => $kind->key(),
                    'project_id' => $project->getKey(),
                    'subject_id' => $subjectId,
                    'status' => ApprovalStatus::Submitted,
                    'revision_count' => 1,
                    'submitted_by' => $user->getKey(),
                    'submitted_at' => now(),
                ])->save();

                $this->addRevision($item, 1, $snapshot, $note, $user);
                $this->record($item, $project, ApprovalStep::Submitted, $user, $note);

                return $item;
            });
        } catch (UniqueConstraintViolationException) {
            // Someone else sent the same thing at the same moment.
            throw new ApprovalRefused('It was sent for approval a moment ago by someone else. Nothing was changed.');
        }
    }

    /**
     * An approver takes the item to review, so nobody else works on it at the
     * same time. An item held by an approver whose account was deactivated
     * can be taken over.
     *
     * @throws AuthorizationException when the user may not decide the item
     * @throws ApprovalRefused when it isn't waiting, someone else has it, or the four-eyes rule applies
     */
    public function take(User $user, ApprovalItem $item): ApprovalItem
    {
        return $this->step($user, $item, 'decide', function (ApprovalItem $item, Project $project) use ($user): void {
            $heldByInactive = $item->status === ApprovalStatus::InReview && $item->reviewer?->isDeactivated() === true;

            if ($item->status === ApprovalStatus::InReview && $item->reviewer_id === $user->getKey()) {
                throw new ApprovalRefused("You have item #{$item->id} already. Nothing was changed.");
            }

            if ($item->status !== ApprovalStatus::Submitted && ! $heldByInactive) {
                $this->refuseStatus($item);
            }

            $this->refuseOwnItem($user, $item);

            $item->forceFill([
                'status' => ApprovalStatus::InReview,
                'reviewer_id' => $user->getKey(),
                'taken_at' => now(),
            ])->save();

            $this->record($item, $project, ApprovalStep::Taken, $user);
        });
    }

    /**
     * The reviewer gives the item back, for another approver.
     *
     * @throws AuthorizationException when the user may not decide the item
     * @throws ApprovalRefused when the user isn't reviewing it
     */
    public function putBack(User $user, ApprovalItem $item): ApprovalItem
    {
        return $this->step($user, $item, 'decide', function (ApprovalItem $item, Project $project) use ($user): void {
            $this->refuseUnlessReviewing($user, $item);

            $item->forceFill([
                'status' => ApprovalStatus::Submitted,
                'reviewer_id' => null,
                'taken_at' => null,
            ])->save();

            $this->record($item, $project, ApprovalStep::PutBack, $user);
        });
    }

    /**
     * Approves the latest revision and publishes it.
     *
     * @throws AuthorizationException when the user may not decide the item
     * @throws ApprovalRefused when the user isn't reviewing it, the four-eyes rule applies, or it can't be approved as sent
     */
    public function approve(User $user, ApprovalItem $item, ?string $note = null): ApprovalItem
    {
        $note = self::optional($note);

        return $this->step($user, $item, 'decide', function (ApprovalItem $item, Project $project) use ($user, $note): void {
            $this->refuseUnlessReviewing($user, $item);
            $selfApproved = $this->refuseOwnItem($user, $item);

            $kind = $this->kinds->get($item->kind);
            $snapshot = $item->latestRevision->snapshot;
            $this->refuseUnless($kind->whyNotApprovable($snapshot, $project, $item->subject_id));

            $kind->publish($user, $item, $snapshot, $project);

            $item->forceFill([
                'status' => ApprovalStatus::Approved,
                'decided_by' => $user->getKey(),
                'decided_at' => now(),
                'self_approved' => $selfApproved,
            ])->save();

            $this->record($item, $project, ApprovalStep::Approved, $user, $note, $selfApproved ? ['self_approved' => 'yes, the four-eyes rule was off'] : []);
        });
    }

    /**
     * Returns the item to the people who send it, with what to change. The
     * public site doesn't change.
     *
     * @throws AuthorizationException when the user may not decide the item
     * @throws ApprovalRefused when the user isn't reviewing it, or the reason is missing or too long
     */
    public function returnForChanges(User $user, ApprovalItem $item, string $reason): ApprovalItem
    {
        return $this->decideWithReason($user, $item, $reason, ApprovalStatus::Returned, ApprovalStep::Returned);
    }

    /**
     * Rejects the item for good, with a reason. The public site doesn't
     * change; it can be sent again later as a new item.
     *
     * @throws AuthorizationException when the user may not decide the item
     * @throws ApprovalRefused when the user isn't reviewing it, or the reason is missing or too long
     */
    public function reject(User $user, ApprovalItem $item, string $reason): ApprovalItem
    {
        return $this->decideWithReason($user, $item, $reason, ApprovalStatus::Rejected, ApprovalStep::Rejected);
    }

    /**
     * Sends a returned item again, with a new copy of what the public would
     * see: from $proposal when given, otherwise from what was sent last time,
     * as the project is now. Anyone who may send this kind for the project
     * may, so a colleague can fix it.
     *
     * @param  array<string, mixed>|null  $proposal
     *
     * @throws AuthorizationException when the user may not send it
     * @throws ApprovalRefused when it wasn't returned, can't be sent now, the proposal isn't valid, or the note is missing or too long
     */
    public function resubmit(User $user, ApprovalItem $item, ?string $note = null, ?array $proposal = null): ApprovalItem
    {
        $note = $this->noteFor($this->kinds->get($item->kind), $note);

        return $this->step($user, $item, 'view', function (ApprovalItem $item, Project $project) use ($user, $note, $proposal): void {
            $kind = $this->kinds->get($item->kind);
            $this->gate->forUser($user)->authorize('submit', [ApprovalItem::class, $kind, $project]);

            if ($item->status !== ApprovalStatus::Returned) {
                $this->refuseStatus($item);
            }

            $this->refuseUnless($kind->whyNotSubmittable($project, $item->subject_id));

            $number = $item->revision_count + 1;
            $proposal ??= $kind->proposal($item->latestRevision->snapshot);
            $this->addRevision($item, $number, $kind->snapshot($project, $item->subject_id, $proposal), $note, $user);

            $item->forceFill([
                'status' => ApprovalStatus::Submitted,
                'revision_count' => $number,
                'submitted_by' => $user->getKey(),
                'submitted_at' => now(),
                'reviewer_id' => null,
                'taken_at' => null,
                'decided_by' => null,
                'decided_at' => null,
            ])->save();

            $this->record($item, $project, ApprovalStep::Resubmitted, $user, $note);
        });
    }

    /**
     * Someone who sent the item takes it back before an approver reviews it,
     * or after it was returned.
     *
     * @throws AuthorizationException when the user may not see the item
     * @throws ApprovalRefused when they didn't send it, or it is in review or decided
     */
    public function withdraw(User $user, ApprovalItem $item, ?string $note = null): ApprovalItem
    {
        $note = self::optional($note);

        return $this->step($user, $item, 'view', function (ApprovalItem $item, Project $project) use ($user, $note): void {
            if (! $item->wasSentBy($user)) {
                throw new ApprovalRefused("Only someone who sent item #{$item->id} can withdraw it. Nothing was changed.");
            }

            if (! in_array($item->status, [ApprovalStatus::Submitted, ApprovalStatus::Returned], true)) {
                $this->refuseStatus($item);
            }

            $item->forceFill([
                'status' => ApprovalStatus::Withdrawn,
                'decided_by' => null,
                'decided_at' => null,
            ])->save();

            $this->record($item, $project, ApprovalStep::Withdrawn, $user, $note);
        });
    }

    /**
     * Why the latest revision can't be approved as it is, or null. For the
     * screen, so it can say so before anyone tries.
     */
    public function whyNotApprovable(ApprovalItem $item): ?string
    {
        if (! $this->kinds->has($item->kind)) {
            return 'The portal no longer knows this kind of item.';
        }

        return $this->kinds->get($item->kind)
            ->whyNotApprovable($item->latestRevision->snapshot, $item->project, $item->subject_id);
    }

    /** Whether the four-eyes rule stops the user deciding the item. For the screen. */
    public function blockedByFourEyes(User $user, ApprovalItem $item): bool
    {
        return $item->wasSentBy($user) && $this->fourEyes->applies();
    }

    private function decideWithReason(User $user, ApprovalItem $item, string $reason, ApprovalStatus $status, ApprovalStep $step): ApprovalItem
    {
        $reason = self::required($reason);

        return $this->step($user, $item, 'decide', function (ApprovalItem $item, Project $project) use ($user, $reason, $status, $step): void {
            $this->refuseUnlessReviewing($user, $item);

            $item->forceFill([
                'status' => $status,
                'decided_by' => $user->getKey(),
                'decided_at' => now(),
            ])->save();

            $this->record($item, $project, $step, $user, $reason);
        });
    }

    /**
     * Locks the project, then the item, and checks the user may take a step
     * of this kind on it, before $change.
     *
     * @param  Closure(ApprovalItem, Project): void  $change
     */
    private function step(User $user, ApprovalItem $item, string $ability, Closure $change): ApprovalItem
    {
        return DB::transaction(function () use ($user, $item, $ability, $change): ApprovalItem {
            $project = $this->lockProject($item->project_id);
            $item = ApprovalItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
            $item->setRelation('project', $project);

            $this->gate->forUser($user)->authorize($ability, $item);
            $change($item, $project);

            return $item;
        });
    }

    private function lockProject(mixed $id): Project
    {
        return Project::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /** @param  array<string, mixed>  $snapshot */
    private function addRevision(ApprovalItem $item, int $number, array $snapshot, ?string $note, User $user): void
    {
        $revision = new ApprovalRevision;
        $revision->forceFill([
            'approval_item_id' => $item->getKey(),
            'number' => $number,
            'snapshot' => $snapshot,
            'note' => $note,
            'submitted_by' => $user->getKey(),
        ])->save();

        // Whoever holds the item reads the new revision from now on.
        $item->setRelation('latestRevision', $revision);
        $item->unsetRelation('revisions');
    }

    /**
     * The item's history and the audit log, with the same facts.
     *
     * @param  array<string, string>  $details
     */
    private function record(ApprovalItem $item, Project $project, ApprovalStep $step, User $user, ?string $text = null, array $details = []): void
    {
        $event = new ApprovalEvent;
        $event->forceFill([
            'approval_item_id' => $item->getKey(),
            'step' => $step,
            'user_id' => $user->getKey(),
            'revision' => $item->revision_count,
            'text' => $text,
        ])->save();

        $this->audit->record($step->auditEvent(), $project, [
            'item' => "#{$item->id}",
            'what' => $this->kinds->label($item->kind),
            ...($text === null ? [] : [in_array($step->value, ApprovalStep::NEED_A_REASON, true) ? 'reason' : 'note' => $text]),
            ...$details,
        ], $user);

        // Sent after the transaction commits, and dropped if it rolls back.
        $this->events->dispatch(new ApprovalStepTaken($item->id, $step, (int) $user->getKey(), $text));
    }

    /**
     * Refuses when the user sent the item and the four-eyes rule applies.
     * Otherwise says whether this is a self-approval.
     */
    private function refuseOwnItem(User $user, ApprovalItem $item): bool
    {
        if (! $item->wasSentBy($user)) {
            return false;
        }

        if ($this->fourEyes->applies()) {
            throw new ApprovalRefused("You sent item #{$item->id}, so another approver decides it (four-eyes rule). Nothing was changed.");
        }

        return true;
    }

    private function refuseUnlessReviewing(User $user, ApprovalItem $item): void
    {
        if ($item->status === ApprovalStatus::Submitted) {
            throw new ApprovalRefused("Take item #{$item->id} to review first, so nobody else works on it at the same time. Nothing was changed.");
        }

        if ($item->status !== ApprovalStatus::InReview) {
            $this->refuseStatus($item);
        }

        if ($item->reviewer_id !== $user->getKey()) {
            $name = $item->reviewer->name ?? 'another approver';

            throw new ApprovalRefused("Item #{$item->id} is with {$name}. Nothing was changed.");
        }
    }

    /** @throws ApprovalRefused always, saying where the item is */
    private function refuseStatus(ApprovalItem $item): never
    {
        $where = match ($item->status) {
            ApprovalStatus::Submitted => 'is waiting for an approver',
            ApprovalStatus::InReview => 'is in review with '.($item->reviewer->name ?? 'another approver'),
            ApprovalStatus::Returned => 'was returned for changes',
            ApprovalStatus::Approved => 'was approved already',
            ApprovalStatus::Rejected => 'was rejected',
            ApprovalStatus::Withdrawn => 'was withdrawn',
        };

        throw new ApprovalRefused("Item #{$item->id} {$where}. Nothing was changed.");
    }

    private function refuseUnless(?string $why): void
    {
        if ($why !== null) {
            throw new ApprovalRefused("{$why} Nothing was changed.");
        }
    }

    /** @throws ApprovalRefused when the reason is empty or too long */
    private static function required(string $reason): string
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new ApprovalRefused('Give a reason, so the people who sent it know what to change. Nothing was changed.');
        }

        return self::limited($reason);
    }

    /** @throws ApprovalRefused when the kind needs a reason and there is none, or the note is too long */
    private function noteFor(ApprovalKind $kind, ?string $note): ?string
    {
        $note = self::optional($note);

        if ($note === null && $kind->needsReason()) {
            throw new ApprovalRefused('Give a reason, so the approver knows why. Nothing was changed.');
        }

        return $note;
    }

    /** @throws ApprovalRefused when the note is too long */
    private static function optional(?string $note): ?string
    {
        $note = trim($note ?? '');

        return $note === '' ? null : self::limited($note);
    }

    private static function limited(string $text): string
    {
        if (mb_strlen($text) > self::MAX_TEXT_LENGTH) {
            throw new ApprovalRefused('The text is longer than '.self::MAX_TEXT_LENGTH.' characters. Nothing was changed.');
        }

        return $text;
    }
}
