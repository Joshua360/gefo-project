<?php

namespace App\Modules\MonitoringEvaluation\Progress;

use App\Modules\MonitoringEvaluation\Enums\ProgressStatus;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;

/**
 * Checks and cleans a progress update as staff write it. The form checks
 * the same things first; this is the rule that holds whatever calls
 * Approvals. Refusals say what to fix and that nothing was changed.
 *
 * The period has ended (it ends today at the latest), so an update reports
 * what happened; a mistyped year can't push it ahead of every later update.
 */
final class ProgressUpdateInput
{
    public const int MAX_SUMMARY_LENGTH = 5000;

    public const int MAX_MILESTONES = 30;

    /** The keys a proposal holds, as the form sends them. */
    public const array KEYS = ['period_start', 'period_end', 'status', 'summary', 'milestones'];

    /**
     * @param  array<string, mixed>  $proposal
     * @return array{period_start: string, period_end: string, status: string|null, summary: string, milestones: list<int>}
     *
     * @throws TrackingRefused
     */
    public static function check(array $proposal): array
    {
        $start = TrackingInput::pastDate($proposal['period_start'] ?? null, 'start of the period');
        $end = TrackingInput::pastDate($proposal['period_end'] ?? null, 'end of the period');

        if ($end < $start) {
            throw new TrackingRefused('The period must end on or after the day it starts. Nothing was changed.');
        }

        return [
            'period_start' => $start,
            'period_end' => $end,
            'status' => self::status($proposal['status'] ?? null),
            'summary' => self::summary($proposal['summary'] ?? null),
            'milestones' => self::milestoneIds($proposal['milestones'] ?? []),
        ];
    }

    /** @throws TrackingRefused */
    private static function status(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $status = is_string($value) ? ProgressStatus::tryFrom($value) : null;

        if ($status === null) {
            throw new TrackingRefused('Choose the status from the list, or leave it empty. Nothing was changed.');
        }

        return $status->value;
    }

    /**
     * Plain text: control characters other than line breaks and tabs are
     * dropped, line breaks are made the same, and blank lines kept to one.
     *
     * @throws TrackingRefused
     */
    private static function summary(mixed $value): string
    {
        $summary = is_string($value) ? $value : '';
        $summary = str_replace(["\r\n", "\r"], "\n", $summary);
        $summary = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $summary);
        $summary = trim((string) preg_replace("/\n{3,}/", "\n\n", $summary));

        if ($summary === '') {
            throw new TrackingRefused('Write the summary: what the project did in the period. Nothing was changed.');
        }

        if (mb_strlen($summary) > self::MAX_SUMMARY_LENGTH) {
            throw new TrackingRefused('The summary is longer than '.self::MAX_SUMMARY_LENGTH.' characters. Nothing was changed.');
        }

        return $summary;
    }

    /**
     * The chosen milestones' ids, each once.
     *
     * @return list<int>
     *
     * @throws TrackingRefused
     */
    private static function milestoneIds(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (! is_array($value)) {
            throw new TrackingRefused('Choose the milestones from the list. Nothing was changed.');
        }

        $ids = [];

        foreach ($value as $given) {
            $id = match (true) {
                is_int($given) => $given,
                is_string($given) && preg_match('/^[1-9][0-9]{0,17}$/', $given) === 1 => (int) $given,
                default => 0,
            };

            if ($id <= 0) {
                throw new TrackingRefused('Choose the milestones from the list. Nothing was changed.');
            }

            $ids[$id] = $id;
        }

        if (count($ids) > self::MAX_MILESTONES) {
            throw new TrackingRefused('Choose at most '.self::MAX_MILESTONES.' milestones. Nothing was changed.');
        }

        return array_values($ids);
    }
}
