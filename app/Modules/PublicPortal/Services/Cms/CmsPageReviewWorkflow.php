<?php

namespace App\Modules\PublicPortal\Services\Cms;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Models\Cms\CmsPageReviewEvent;
use App\Modules\PublicPortal\Models\Cms\CmsPageRevision;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Local-first editorial handoff. Decisions belong to immutable saved revisions. */
final class CmsPageReviewWorkflow
{
    public const LABELS = [
        'not_submitted' => 'Not submitted',
        'submitted' => 'Awaiting review',
        'approved' => 'Approved',
        'changes_requested' => 'Changes requested',
    ];

    /** @return array{status:string,label:string,event:?CmsPageReviewEvent} */
    public function state(CmsPageRevision $revision): array
    {
        $event = $revision->latestReviewEvent;
        $status = $event?->action ?? 'not_submitted';

        return ['status' => $status, 'label' => self::LABELS[$status] ?? 'Not submitted', 'event' => $event];
    }

    public function approved(CmsPageRevision $revision): bool
    {
        return $this->state($revision)['status'] === 'approved';
    }

    /** @return CmsPageReviewEvent */
    public function act(User $actor, CmsPage $page, int $revisionId, int $expectedEventId, string $action, ?string $note): CmsPageReviewEvent
    {
        if (!in_array($action, ['submit', 'approve', 'request_changes'], true)) {
            throw ValidationException::withMessages(['review' => 'Unsupported review action.']);
        }
        if (!CmsAccess::enabled() || !$actor->exists) {
            throw new AuthorizationException('CMS review is unavailable.');
        }
        $current = User::query()->find($actor->getKey());
        if (!$current || !CmsAccess::canEdit($current)) {
            throw new AuthorizationException('CMS editor access required.');
        }
        Gate::forUser($current)->authorize('update', $page);
        if ($action !== 'submit') {
            Gate::forUser($current)->authorize('gef-cms-publish');
        }
        $note = trim((string) $note);
        if (mb_strlen($note) > 1500 || ($action === 'request_changes' && $note === '')) {
            throw ValidationException::withMessages(['note' => 'Provide a review note of no more than 1,500 characters. Changes requested must explain what to fix.']);
        }

        return DB::transaction(function () use ($current, $page, $revisionId, $expectedEventId, $action, $note): CmsPageReviewEvent {
            $locked = CmsPage::query()->lockForUpdate()->findOrFail($page->getKey());
            $latest = $locked->revisions()->orderByDesc('revision_number')->firstOrFail();
            if ((int) $latest->getKey() !== $revisionId) {
                throw ValidationException::withMessages(['review' => 'A newer draft exists. Reopen its review before taking action.']);
            }
            $last = CmsPageReviewEvent::query()->where('page_revision_id', $revisionId)
                ->orderByDesc('id')->first();
            if ((int) ($last?->getKey() ?? 0) !== $expectedEventId) {
                throw ValidationException::withMessages(['review' => 'Another reviewer updated this revision. Reload before continuing.']);
            }

            if ($action === 'submit') {
                if ($last !== null) {
                    throw ValidationException::withMessages(['review' => 'This revision has already been reviewed. Save a new draft before resubmitting.']);
                }
                $quality = app(CmsPageEditorialReview::class)->inspect($locked, $latest);
                if (!$quality['ready']) {
                    throw ValidationException::withMessages(['review' => 'Fix the content checks before submitting: '.implode(' ', $quality['blockers'])]);
                }
            } else {
                if ($last?->action !== 'submitted') {
                    throw ValidationException::withMessages(['review' => 'Only a submitted revision awaiting review can be approved or returned.']);
                }
                // Two-person approval is mandatory if the CMS is ever enabled outside local testing.
                if (!CmsAccess::isDevelopment() && (int) $latest->created_by === (int) $current->getKey()) {
                    throw ValidationException::withMessages(['review' => 'The author cannot approve their own revision. Assign another publisher.']);
                }
                if ($action === 'approve') {
                    $quality = app(CmsPageEditorialReview::class)->inspect($locked, $latest);
                    if (!$quality['ready']) {
                        throw ValidationException::withMessages(['review' => 'Resolve editorial blockers before approving: '.implode(' ', $quality['blockers'])]);
                    }
                }
            }

            $event = new CmsPageReviewEvent;
            $event->forceFill([
                'page_id' => $locked->getKey(),
                'page_revision_id' => $latest->getKey(),
                'actor_id' => $current->getKey(),
                'action' => match ($action) { 'submit' => 'submitted', 'approve' => 'approved', default => 'changes_requested' },
                'note' => $note === '' ? null : $note,
                'created_at' => now(),
            ])->save();

            return $event;
        });
    }
}
