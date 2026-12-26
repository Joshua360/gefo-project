<?php

namespace App\Modules\BusinessProcesses\Approvals;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Config\Repository;

/**
 * Working days in Kenya, for Approvals' deadlines and the digest (step 9d):
 * Monday to Friday in Nairobi time, except the holidays GEF_APPROVALS_HOLIDAYS
 * lists, as "12-25" for every year or "2027-03-26" for one date. An entry in
 * any other form is ignored.
 */
final readonly class WorkingDays
{
    /** The furthest any count looks: ten years of days, so a bad setting can't loop forever. */
    private const int MAX_DAYS = 3660;

    /**
     * @param  list<string>  $everyYear  "m-d"
     * @param  list<string>  $once  "Y-m-d"
     */
    public function __construct(
        public string $timezone,
        private array $everyYear = [],
        private array $once = [],
    ) {}

    public static function fromConfig(Repository $config): self
    {
        $everyYear = [];
        $once = [];

        foreach (explode(',', (string) $config->get('gef_approvals.holidays', '')) as $entry) {
            $entry = trim($entry);

            if (preg_match('/^(\d{2})-(\d{2})$/', $entry, $day) === 1 && checkdate((int) $day[1], (int) $day[2], 2024)) {
                $everyYear[] = $entry;
            } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $entry, $day) === 1 && checkdate((int) $day[2], (int) $day[3], (int) $day[1])) {
                $once[] = $entry;
            }
        }

        return new self((string) $config->get('gef_staff.display_timezone', 'Africa/Nairobi'), $everyYear, $once);
    }

    /** Whether the day $moment falls on, in Nairobi, is a working day. */
    public function isWorkingDay(DateTimeInterface $moment): bool
    {
        $day = $this->local($moment);

        return ! $day->isWeekend()
            && ! in_array($day->format('m-d'), $this->everyYear, true)
            && ! in_array($day->format('Y-m-d'), $this->once, true);
    }

    /**
     * How many working days have passed since $from: those after its day, up
     * to and including $to's day.
     */
    public function between(DateTimeInterface $from, DateTimeInterface $to): int
    {
        $day = $this->local($from)->startOfDay()->addDay();
        $last = $this->local($to)->startOfDay();
        $count = 0;

        for ($i = 0; $day <= $last && $i < self::MAX_DAYS; $i++, $day = $day->addDay()) {
            $count += $this->isWorkingDay($day) ? 1 : 0;
        }

        return $count;
    }

    /**
     * The start of the $count-th working day back, counting $now's day if it
     * is one. Anything sent before it has waited $count working days or more.
     */
    public function startOfWorkingDaysBack(DateTimeInterface $now, int $count): CarbonImmutable
    {
        $day = $this->local($now)->startOfDay();
        $found = 0;

        for ($i = 0; $i < self::MAX_DAYS; $i++, $day = $day->subDay()) {
            if ($this->isWorkingDay($day) && ++$found === $count) {
                break;
            }
        }

        return $day;
    }

    private function local(DateTimeInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone($this->timezone);
    }
}
