<?php

namespace App\Modules\PublicPortal\Http\Controllers;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Services\Cms\CmsAccess;
use App\Modules\PublicPortal\Services\Cms\CmsPageReviewWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class CmsPageReviewController
{
    public function __invoke(Request $request, CmsPage $page, CmsPageReviewWorkflow $workflow): RedirectResponse
    {
        abort_unless(CmsAccess::enabled(), 404);
        $actor = $request->user('web');
        abort_unless($actor instanceof User, 403);
        $data = $request->validate([
            'revision_id' => ['required', 'integer', 'min:1'],
            'expected_event_id' => ['required', 'integer', 'min:0'],
            'action' => ['required', 'in:submit,approve,request_changes'],
            'note' => ['nullable', 'string', 'max:1500'],
        ]);
        $event = $workflow->act($actor, $page, (int) $data['revision_id'], (int) $data['expected_event_id'], $data['action'], $data['note'] ?? null);
        $revision = $event->revision;
        $message = match ($event->action) {
            'submitted' => 'Saved revision submitted for editorial review.',
            'approved' => 'Saved revision approved. Publication is still a separate publisher action.',
            default => 'Changes requested. The editor must save a new revision before resubmitting.',
        };

        return redirect()->route('gef.cms.pages.history', ['page' => $page->getKey(), 'revision' => $revision->revision_number])
            ->with('cms_review_status', $message);
    }
}
