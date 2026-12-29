<?php

namespace App\Modules\PublicPortal\Http\Controllers;

use App\Models\User;
use App\Modules\PublicPortal\Services\Cms\CmsAccess;
use App\Modules\PublicPortal\Services\Cms\CmsContentReviewWorkflow;
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class CmsContentReviewController
{
    public function __invoke(Request $request, string $kind, string $record, CmsContentReviewWorkflow $workflow): RedirectResponse
    {
        abort_unless(CmsAccess::enabled() && isset(CmsContentReviewWorkflow::TYPES[$kind]), 404);
        $actor = $request->user('web');
        abort_unless($actor instanceof User, 403);
        $data = $request->validate([
            'revision_id' => ['required', 'integer', 'min:1'],
            'expected_event_id' => ['required', 'integer', 'min:0'],
            'action' => ['required', 'in:submit,approve,request_changes'],
            'note' => ['nullable', 'string', 'max:1500'],
        ]);
        $event = $workflow->act($actor, $kind, (int) $record, (int) $data['revision_id'],
            (int) $data['expected_event_id'], $data['action'], $data['note'] ?? null);
        $message = match ($event->action) {
            'submitted' => 'Revision submitted for editorial review.',
            'approved' => 'Revision approved. Publication remains a separate action.',
            default => 'Changes requested. Save a new draft after addressing the feedback.',
        };

        return redirect()->route(LocalPublicationService::HISTORY[$kind], [$kind => $record])
            ->with('cms_review_status', $message);
    }
}
