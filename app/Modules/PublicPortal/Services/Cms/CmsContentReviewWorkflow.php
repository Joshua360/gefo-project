<?php

namespace App\Modules\PublicPortal\Services\Cms;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\{CmsArticle,CmsBanner,CmsMenu,CmsSetting,CmsContentReviewEvent};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Shared human-review state machine for non-page CMS content. */
final class CmsContentReviewWorkflow
{
    public const TYPES = [
        'article' => CmsArticle::class,
        'banner' => CmsBanner::class,
        'menu' => CmsMenu::class,
        'setting' => CmsSetting::class,
    ];

    public const LABELS = CmsPageReviewWorkflow::LABELS;

    /** @return array{status:string,label:string,event:?CmsContentReviewEvent} */
    public function state(Model $revision): array
    {
        $event = $revision->latestReviewEvent;
        $status = $event?->action ?? 'not_submitted';
        return ['status' => $status, 'label' => self::LABELS[$status] ?? self::LABELS['not_submitted'], 'event' => $event];
    }

    public function approved(Model $revision): bool
    {
        return $this->state($revision)['status'] === 'approved';
    }

    public function act(User $actor, string $kind, int $recordId, int $revisionId, int $expectedEventId, string $action, ?string $note): CmsContentReviewEvent
    {
        if (!isset(self::TYPES[$kind]) || !in_array($action, ['submit', 'approve', 'request_changes'], true)) {
            throw ValidationException::withMessages(['review' => 'Unsupported editorial review request.']);
        }
        if (!CmsAccess::enabled() || !$actor->exists) {
            throw new AuthorizationException('CMS editorial review is unavailable.');
        }
        $current = User::query()->find($actor->getKey());
        if (!$current || !CmsAccess::canEdit($current)) {
            throw new AuthorizationException('CMS editor access required.');
        }
        $class = self::TYPES[$kind];
        $record = $class::query()->findOrFail($recordId);
        Gate::forUser($current)->authorize('update', $record);
        if ($action !== 'submit') {
            Gate::forUser($current)->authorize('gef-cms-publish');
        }
        $note = trim((string) $note);
        if (mb_strlen($note) > 1500 || ($action === 'request_changes' && $note === '')) {
            throw ValidationException::withMessages(['note' => 'Notes must be at most 1,500 characters. Explain all requested changes.']);
        }

        return DB::transaction(function () use ($current, $kind, $class, $recordId, $revisionId, $expectedEventId, $action, $note): CmsContentReviewEvent {
            $locked = $class::query()->lockForUpdate()->findOrFail($recordId);
            Gate::forUser($current)->authorize('update', $locked);
            $latest = $locked->revisions()->orderByDesc('revision_number')->firstOrFail();
            if ((int) $latest->getKey() !== $revisionId) {
                throw ValidationException::withMessages(['review' => 'A newer draft exists. Open its history and review that revision.']);
            }
            $revisionColumn = $kind.'_revision_id';
            $last = CmsContentReviewEvent::query()->where($revisionColumn, $revisionId)->orderByDesc('id')->first();
            if ((int) ($last?->getKey() ?? 0) !== $expectedEventId) {
                throw ValidationException::withMessages(['review' => 'Review status changed in another session. Reload before continuing.']);
            }

            if ($action === 'submit') {
                if ($last !== null) {
                    throw ValidationException::withMessages(['review' => 'This revision was already reviewed. Save a new revision to resubmit.']);
                }
            } else {
                if ($last?->action !== 'submitted') {
                    throw ValidationException::withMessages(['review' => 'Only a revision awaiting review may be approved or returned.']);
                }
                if (!CmsAccess::isDevelopment() && (int) $latest->created_by === (int) $current->getKey()) {
                    throw ValidationException::withMessages(['review' => 'The author cannot approve or reject their own revision.']);
                }
            }

            if (in_array($action, ['submit', 'approve'], true)) {
                $checks = app(CmsContentEditorialChecks::class)->inspect($kind, $locked, $latest);
                if (!$checks['ready']) {
                    throw ValidationException::withMessages(['review' => 'Resolve editorial blockers first: '.implode(' ', $checks['blockers'])]);
                }
            }

            $event = new CmsContentReviewEvent;
            $event->forceFill([
                'kind' => $kind,
                $kind.'_id' => $locked->getKey(),
                $revisionColumn => $latest->getKey(),
                'actor_id' => $current->getKey(),
                'action' => match ($action) {
                    'submit' => 'submitted', 'approve' => 'approved', default => 'changes_requested',
                },
                'note' => $note === '' ? null : $note,
                'created_at' => now(),
            ])->save();
            return $event;
        });
    }
}
