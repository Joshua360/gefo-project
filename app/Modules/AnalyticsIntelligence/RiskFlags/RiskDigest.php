<?php

namespace App\Modules\AnalyticsIntelligence\RiskFlags;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Models\RiskFlag;
use App\Modules\AnalyticsIntelligence\Models\UpdateRequest;
use App\Modules\BusinessProcesses\Approvals\ApprovalInbox;
use App\Modules\BusinessProcesses\Approvals\OverdueRule;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Enums\NoticeType;
use App\Modules\BusinessProcesses\Models\NoticeDelivery;
use App\Modules\BusinessProcesses\Notices\ApprovalNoticeRecipients;
use App\Modules\BusinessProcesses\Notices\Notice;
use App\Modules\BusinessProcesses\Notices\NoticeSender;
use App\Modules\IdentityAdministration\Access\StaffAccess;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\Models\Project;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Pages\Dashboard;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The approvers' weekly email (step 10c), on Mondays at 07:00 Nairobi time:
 * the risk flags raised and cleared in the past seven days, what is open,
 * the projects the flags can't check, the open requests for an update
 * (step 10d), what waits in Approvals, and the
 * week's GEF syncs. Every OFP approver who may open the dashboard gets it,
 * once a week however often it runs; it tells nobody about a project they
 * can't reach.
 */
final readonly class RiskDigest
{
    /** The most new or cleared flags one email lists; the dashboard has the rest. */
    public const int MAX_LISTED = 20;

    public function __construct(
        private ApprovalNoticeRecipients $recipients,
        private StaffAccess $access,
        private RiskRules $rules,
        private UncheckedProjects $unchecked,
        private ApprovalInbox $inbox,
        private OverdueRule $overdue,
        private NoticeSender $sender,
        private Repository $config,
    ) {}

    public function send(?CarbonImmutable $now = null): RiskDigestResult
    {
        $now ??= CarbonImmutable::now();
        $week = $now->setTimezone($this->timezone())->startOfWeek(CarbonInterface::MONDAY);
        $since = $now->subDays(7);
        $result = new RiskDigestResult;

        foreach ($this->recipients->activeApprovers() as $approver) {
            if (! $this->access->canViewDashboard($approver)) {
                $result->cannotSeeDashboard++;
            } elseif ($this->hadOneAlready($approver, $week)) {
                $result->hadItAlready++;
            } elseif ($this->sender->send($this->notice($approver, $since, $now), [$approver], digestOn: $week) !== []) {
                $result->sent++;
            } else {
                $result->hadItAlready++;
            }
        }

        return $result;
    }

    private function hadOneAlready(User $approver, CarbonImmutable $week): bool
    {
        return NoticeDelivery::query()
            ->where('user_id', $approver->getKey())
            ->where('notice', NoticeType::RiskDigest->value)
            ->whereDate('digest_on', $week->toDateString())
            ->exists();
    }

    private function notice(User $approver, CarbonImmutable $since, CarbonImmutable $now): Notice
    {
        $raised = $this->flags($approver)->where('raised_at', '>=', $since)->orderBy('raised_at')->orderBy('id')->get();
        $cleared = $this->flags($approver)->where('cleared_at', '>=', $since)->orderBy('cleared_at')->orderBy('id')->get();
        $open = $this->flags($approver)->open()->get(['id', 'project_id']);

        $lines = ['The week to '.$this->day($now).'. The portal checks every project under implementation after each GEF sync, whenever its tracking data changes, and every night.'];
        array_push($lines, ...$this->listed('New flags', $raised, fn (RiskFlag $flag): string => $this->line($flag, $flag->reason)));
        array_push($lines, ...$this->listed('Cleared flags', $cleared, fn (RiskFlag $flag): string => $this->line($flag, 'cleared on '.$this->day($flag->cleared_at).': '.$flag->cleared_note)));
        $lines[] = $open->isEmpty()
            ? 'Open now: no flags.'
            : 'Open now: '.self::count($open->count(), 'flag').' on '.self::count($open->unique('project_id')->count(), 'project').'.';

        $unchecked = count($this->unchecked->reachableBy($approver));
        $lines[] = $unchecked === 0
            ? 'Every project under implementation has what the checks need.'
            : 'Can’t check fully: '.self::count($unchecked, 'project').' under implementation '.($unchecked === 1 ? 'lacks' : 'lack').' what a check needs, such as milestones or PIR ratings. The dashboard lists them.';
        $lines[] = $this->requests($approver, $now);
        $lines[] = $this->approvals($approver, $now);
        $lines[] = $this->syncs($since);

        return new Notice(
            type: NoticeType::RiskDigest,
            subject: sprintf('Risk flags this week: %d new, %d cleared, %d open', $raised->count(), $cleared->count(), $open->count()),
            lines: $lines,
            url: Dashboard::getUrl(isAbsolute: false, panel: 'admin'),
            inApp: false,
        );
    }

    /** @return Builder<RiskFlag> the flags on projects the approver may reach */
    private function flags(User $approver): Builder
    {
        return RiskFlag::query()
            ->with('project:id,gef_project_id,gef_title')
            ->whereHas('project', static function (Builder $projects) use ($approver): void {
                /** @var Builder<Project> $projects */
                $projects->visibleTo($approver);
            });
    }

    /**
     * @param  Collection<int, RiskFlag>  $flags
     * @param  callable(RiskFlag): string  $line
     * @return list<string>
     */
    private function listed(string $heading, Collection $flags, callable $line): array
    {
        if ($flags->isEmpty()) {
            return ["{$heading}: none."];
        }

        $lines = ["{$heading} ({$flags->count()}):"];

        foreach ($flags->take(self::MAX_LISTED) as $flag) {
            $lines[] = $line($flag);
        }

        if ($flags->count() > self::MAX_LISTED) {
            $lines[] = 'And '.($flags->count() - self::MAX_LISTED).' more on the dashboard.';
        }

        return $lines;
    }

    private function line(RiskFlag $flag, ?string $detail): string
    {
        return implode(' · ', array_filter([
            "GEF {$flag->project->gef_project_id} {$flag->project->gef_title}",
            $this->rules->label($flag->rule),
            $detail,
        ]));
    }

    /** The requests for an update still open on projects the approver may reach (step 10d). */
    private function requests(User $approver, CarbonImmutable $now): string
    {
        $today = $now->setTimezone($this->timezone())->toDateString();
        $open = UpdateRequest::query()
            ->open()
            ->whereHas('project', static function (Builder $projects) use ($approver): void {
                /** @var Builder<Project> $projects */
                $projects->visibleTo($approver);
            })
            ->get(['id', 'due_on']);

        if ($open->isEmpty()) {
            return 'Update requests: none open.';
        }

        $overdue = $open->filter(static fn (UpdateRequest $request): bool => $request->isOverdue($today))->count();

        return "Update requests: {$open->count()} open".($overdue === 0 ? '.' : ", {$overdue} of them overdue.");
    }

    private function approvals(User $approver, CarbonImmutable $now): string
    {
        $waiting = $this->inbox->itemsFor($approver)->whereIn('status', ApprovalStatus::WITH_APPROVERS);
        $count = (clone $waiting)->count();

        if ($count === 0) {
            return 'Approvals: nothing waits for an approver.';
        }

        $this->overdue->scope($waiting, $now);
        $overdue = $waiting->count();

        return 'Approvals: '.self::count($count, 'item').($count === 1 ? ' waits' : ' wait').' for an approver'.($overdue === 0 ? '.' : ", {$overdue} of them overdue.");
    }

    private function syncs(CarbonImmutable $since): string
    {
        $runs = SyncRun::query()->where('started_at', '>=', $since)->orderBy('started_at')->orderBy('id')->get();

        if ($runs->isEmpty()) {
            return 'GEF sync: no runs this week. Check the scheduler and the queue worker.';
        }

        $failed = $runs->where('status', SyncStatus::Failed)->count();
        $last = $runs->whereNotNull('finished_at')->last();

        return 'GEF sync: '.self::count($runs->count(), 'run').' this week'.($failed === 0 ? '' : ", {$failed} failed").'.'
            .($last === null ? '' : ' The last finished on '.$this->day($last->finished_at).': '.$last->status->label().'.');
    }

    private function day(?CarbonInterface $time): string
    {
        return $time === null ? '' : $time->setTimezone($this->timezone())->format('j M Y');
    }

    private static function count(int $count, string $thing): string
    {
        return $count.' '.$thing.($count === 1 ? '' : 's');
    }

    private function timezone(): string
    {
        $timezone = $this->config->get('gef_staff.display_timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : 'Africa/Nairobi';
    }
}
