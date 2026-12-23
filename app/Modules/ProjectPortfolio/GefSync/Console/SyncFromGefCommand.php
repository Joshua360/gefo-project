<?php

namespace App\Modules\ProjectPortfolio\GefSync\Console;

use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use Illuminate\Console\Command;

/** Runs the GEF sync now, from the command line. */
final class SyncFromGefCommand extends Command
{
    private const int MAX_REASON_LENGTH = 500;

    protected $signature = 'gef:sync {--reason= : Why you are running it; kept with the run}';

    protected $description = "Fetch GEF's IATI files and apply what changed to the projects (F01)";

    public function handle(GefSync $sync): int
    {
        $reason = trim((string) $this->option('reason'));

        if (mb_strlen($reason) > self::MAX_REASON_LENGTH) {
            $this->components->error('The reason must be at most '.self::MAX_REASON_LENGTH.' characters.');

            return self::INVALID;
        }

        $run = $sync->run(SyncTrigger::Console, reason: $reason === '' ? null : $reason);

        $this->components->twoColumnDetail('Run', "#{$run->id}");
        $this->components->twoColumnDetail('Result', $run->status->value);
        $this->components->twoColumnDetail('Kenyan activities read', (string) $run->activities);
        $this->components->twoColumnDetail('Activities skipped', (string) $run->activities_skipped);
        $this->components->twoColumnDetail('New projects (drafts)', (string) $run->projects_created);
        $this->components->twoColumnDetail('Changes applied', (string) $run->changes_applied);
        $this->components->twoColumnDetail('Changes waiting for review', (string) $run->changes_pending);
        $this->components->twoColumnDetail('Conflicts', (string) $run->conflicts);

        foreach ($run->warnings as $warning) {
            $this->components->warn($warning);
        }

        if ($run->status === SyncStatus::Failed) {
            $this->components->error((string) $run->error);

            return self::FAILURE;
        }

        $this->components->info($run->status === SyncStatus::UpToDate
            ? "Already up to date: GEF's files have not changed since the last run."
            : 'Done.');

        return self::SUCCESS;
    }
}
