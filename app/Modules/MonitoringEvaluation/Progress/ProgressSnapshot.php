<?php

namespace App\Modules\MonitoringEvaluation\Progress;

use App\Modules\MonitoringEvaluation\Enums\ProgressStatus;

/**
 * A progress update as it was sent for approval: what an approver sees and
 * what approving publishes. It names each milestone reached as it was when
 * sent, with its id so Approvals can check it is still done, and so a
 * returned update can be sent again with the same choice.
 */
final readonly class ProgressSnapshot
{
    /** @param  list<array{id: int, title: string, done_on: string}>  $milestones  in the order they were done */
    public function __construct(
        public string $periodStart,
        public string $periodEnd,
        public ?ProgressStatus $status,
        public string $summary,
        public array $milestones,
    ) {}

    /**
     * Reads what Approvals stored. Anything missing reads as empty, so an
     * item from an older version of this class still shows.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public static function fromArray(array $snapshot): self
    {
        $milestones = [];

        foreach (is_array($snapshot['milestones'] ?? null) ? $snapshot['milestones'] : [] as $milestone) {
            if (is_array($milestone) && is_int($milestone['id'] ?? null) && is_string($milestone['title'] ?? null)) {
                $milestones[] = [
                    'id' => $milestone['id'],
                    'title' => $milestone['title'],
                    'done_on' => is_string($milestone['done_on'] ?? null) ? $milestone['done_on'] : '',
                ];
            }
        }

        return new self(
            self::text($snapshot['period_start'] ?? null),
            self::text($snapshot['period_end'] ?? null),
            ProgressStatus::tryFrom(self::text($snapshot['status'] ?? null)),
            self::text($snapshot['summary'] ?? null),
            $milestones,
        );
    }

    /** @return array{period_start: string, period_end: string, status: string|null, summary: string, milestones: list<array{id: int, title: string, done_on: string}>} */
    public function toArray(): array
    {
        return [
            'period_start' => $this->periodStart,
            'period_end' => $this->periodEnd,
            'status' => $this->status?->value,
            'summary' => $this->summary,
            'milestones' => $this->milestones,
        ];
    }

    /**
     * The proposal it was made from, as the form gives it.
     *
     * @return array{period_start: string, period_end: string, status: string|null, summary: string, milestones: list<int>}
     */
    public function proposal(): array
    {
        return [...$this->toArray(), 'milestones' => $this->milestoneIds()];
    }

    public function period(): string
    {
        return ReportingPeriod::describe($this->periodStart, $this->periodEnd);
    }

    /** @return list<int> */
    public function milestoneIds(): array
    {
        return array_map(static fn (array $milestone): int => $milestone['id'], $this->milestones);
    }

    /**
     * The milestones' names: what the public sees.
     *
     * @return list<string>
     */
    public function milestoneTitles(): array
    {
        return array_map(static fn (array $milestone): string => $milestone['title'], $this->milestones);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
