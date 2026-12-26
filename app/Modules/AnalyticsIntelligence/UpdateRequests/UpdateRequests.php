<?php

namespace App\Modules\AnalyticsIntelligence\UpdateRequests;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Models\RiskFlag;
use App\Modules\AnalyticsIntelligence\Models\UpdateRequest;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskRules;
use App\Modules\BusinessProcesses\Notices\NoticeSender;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;
use App\Modules\ProjectPortfolio\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\DatabaseManager;

/**
 * Requests for an update (step 10d, S10): an approver asks the agency staff
 * who reach a flagged project for an update by a due date, in their bell
 * and by email; one of them marks it done, saying what they updated, and
 * the approver hears back. A project has one open request at a time, so
 * its staff are never asked twice over. Every step is checked here, whatever
 * screen it comes from, and recorded in the audit log. The notices go once
 * the change is committed; a notice that fails is recorded, never thrown.
 */
final readonly class UpdateRequests
{
    public function __construct(
        private UpdateRequestRecipients $recipients,
        private UpdateRequestNotices $notices,
        private NoticeSender $sender,
        private RiskRules $rules,
        private AuditTrail $audit,
        private Gate $gate,
        private DatabaseManager $db,
    ) {}

    /** Why no request can be sent about the project now; null when one can. */
    public function whyCannotSend(Project $project): ?string
    {
        $open = $project->updateRequests()->open()->first();

        if ($open !== null) {
            return 'A request is open already, due '.TrackingInput::show($open->due_on).'. Another can be sent once it is marked done.';
        }

        if (! $project->riskFlags()->open()->exists()) {
            return 'The project has no open risk flags, so there is nothing to ask about.';
        }

        if ($this->recipients->agencyStaff($project)->isEmpty()) {
            return 'Nobody at the project’s agencies has an account yet, so nobody can be asked. Invite its agency staff first.';
        }

        return null;
    }

    /** A first draft of the message: the open flags and why each was raised. */
    public function suggestedMessage(Project $project): string
    {
        $flags = $project->riskFlags()->open()->orderBy('raised_at')->orderBy('id')->get()
            ->map(fn (RiskFlag $flag): string => $this->rules->label($flag->rule).': '.$flag->reason)
            ->all();

        return mb_strimwidth(
            'Please bring this project’s data up to date in the portal. Open risk flags: '.implode(' ', $flags),
            0,
            UpdateRequestInput::MAX_TEXT_LENGTH,
            '…',
        );
    }

    /**
     * @param  mixed  $dueOn  "2027-01-09"
     *
     * @throws AuthorizationException
     * @throws UpdateRequestRefused
     */
    public function send(User $approver, Project $project, ?string $message, mixed $dueOn): UpdateRequest
    {
        $message = UpdateRequestInput::text($message, 'message');
        $dueOn = UpdateRequestInput::dueOn($dueOn, TrackingInput::today());

        $request = $this->db->connection()->transaction(function () use ($approver, $project, $message, $dueOn): UpdateRequest {
            // Sends about one project take turns, so two can't both be open.
            $project = Project::query()->whereKey($project->getKey())->lockForUpdate()->firstOrFail();
            $this->gate->forUser($approver)->authorize('requestUpdate', $project);

            $why = $this->whyCannotSend($project);

            if ($why !== null) {
                throw new UpdateRequestRefused("{$why} Nothing was sent.");
            }

            $request = new UpdateRequest;
            $request->forceFill([
                'project_id' => $project->id,
                'requested_by' => $approver->id,
                'message' => $message,
                'due_on' => $dueOn,
            ])->save();
            $request->setRelation('project', $project);

            $this->audit->record(AuditEvent::UpdateRequested, $project, ['request' => "#{$request->id}", 'due' => TrackingInput::show($dueOn)], $approver);

            return $request;
        });

        $this->db->connection()->afterCommit(fn () => $this->sender->send(
            $this->notices->requested($request, $approver),
            $this->recipients->agencyStaff($request->project),
        ));

        return $request;
    }

    /**
     * @throws AuthorizationException
     * @throws UpdateRequestRefused
     */
    public function markDone(User $staff, UpdateRequest $request, ?string $answer): UpdateRequest
    {
        $answer = UpdateRequestInput::text($answer, 'note on what you updated');

        $request = $this->db->connection()->transaction(function () use ($staff, $request, $answer): UpdateRequest {
            // Read again, locked: someone else may have marked it done since the screen showed it.
            $request = UpdateRequest::query()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();
            $this->gate->forUser($staff)->authorize('answerUpdateRequest', $request->project);

            if (! $request->isOpen()) {
                throw new UpdateRequestRefused('This request was marked done already, by '.($request->answeredBy->name ?? 'someone else')
                    .' on '.self::day($request->answered_at).'. Nothing was changed.');
            }

            $request->forceFill(['answered_by' => $staff->id, 'answered_at' => CarbonImmutable::now(), 'answer' => $answer])->save();

            $this->audit->record(AuditEvent::UpdateRequestDone, $request->project, ['request' => "#{$request->id}"], $staff);

            return $request;
        });

        $this->db->connection()->afterCommit(fn () => $this->sender->send(
            $this->notices->done($request, $staff),
            $this->recipients->answerReceivers($request),
        ));

        return $request;
    }

    private static function day(?CarbonImmutable $moment): string
    {
        return $moment?->setTimezone(SyncRunResource::displayTimezone())->format('j M Y') ?? '';
    }
}
