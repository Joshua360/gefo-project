<?php

namespace App\Modules\AnalyticsIntelligence\UpdateRequests;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Models\UpdateRequest;
use App\Modules\BusinessProcesses\Enums\NoticeType;
use App\Modules\BusinessProcesses\Notices\Notice;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;

/**
 * What the notices about a request for an update say (step 10d): to the
 * agency staff asked, and back to the approver once it is done. Plain text;
 * the bell and the email make it safe to show.
 */
final class UpdateRequestNotices
{
    public function requested(UpdateRequest $request, User $approver): Notice
    {
        $project = self::project($request);
        $due = TrackingInput::show($request->due_on);

        return new Notice(
            type: NoticeType::UpdateRequested,
            subject: "Update requested: {$project}, due {$due}",
            lines: [
                "{$approver->name} asks for an update on {$project} by {$due}.",
                "Their message: {$request->message}",
                'Bring the project’s data up to date in the portal, then mark the request done on the project’s Update requests tab, saying what you updated.',
            ],
            url: self::url($request),
        );
    }

    public function done(UpdateRequest $request, User $answerer): Notice
    {
        $project = self::project($request);
        $sentOn = $request->created_at?->setTimezone(SyncRunResource::displayTimezone())->format('j M Y') ?? '';

        return new Notice(
            type: NoticeType::UpdateRequestDone,
            subject: "Update done: {$project}",
            lines: [
                "{$answerer->name} marked done the request for an update on {$project} that {$request->requestedBy->name} sent on {$sentOn}, due ".TrackingInput::show($request->due_on).'.',
                "What they updated: {$request->answer}",
                "The request: {$request->message}",
            ],
            url: self::url($request),
        );
    }

    private static function project(UpdateRequest $request): string
    {
        return "GEF {$request->project->gef_project_id} {$request->project->gef_title}";
    }

    private static function url(UpdateRequest $request): string
    {
        return ProjectResource::getUrl('view', ['record' => $request->project_id], isAbsolute: false, panel: 'admin');
    }
}
