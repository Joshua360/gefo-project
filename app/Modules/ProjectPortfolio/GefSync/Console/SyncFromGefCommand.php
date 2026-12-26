<?php

namespace App\Modules\ProjectPortfolio\GefSync\Console;

use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExports;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidUpload;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Parsing\IatiFeedReader;
use App\Modules\ProjectPortfolio\GefSync\Reconciliation\ReconciliationReport;
use App\Modules\ProjectPortfolio\GefSync\Running\SyncRuns;
use App\Modules\ProjectPortfolio\GefSync\Uploads\UploadedFeedFile;
use App\Modules\ProjectPortfolio\GefSync\Uploads\UploadedFeeds;
use Illuminate\Console\Command;
use Illuminate\Support\Number;

/**
 * Runs the GEF sync now, from the command line: from GEF's hosts, or from
 * files on this server in place of those that are down.
 */
final class SyncFromGefCommand extends Command
{
    protected $signature = 'gef:sync
        {--reason= : Why you are running it; kept with the run}
        {--file=* : Only when a source is down: feed=path for each file you have, such as --file=kenya=KE.xml or --file=database=projects.csv; the others are downloaded}';

    protected $description = "Fetch GEF's IATI files and project database export and apply what changed to the projects (F01)";

    public function handle(GefSync $sync, SyncRuns $runs, GefSyncSettings $settings, IatiFeedReader $reader, DatabaseExports $exports, ReconciliationReport $report): int
    {
        $reason = trim((string) $this->option('reason'));

        if (mb_strlen($reason) > SyncRun::MAX_REASON_LENGTH) {
            $this->components->error('The reason must be at most '.SyncRun::MAX_REASON_LENGTH.' characters.');

            return self::INVALID;
        }

        /** @var list<string> $files */
        $files = array_values(array_map('strval', (array) $this->option('file')));

        if ($files === []) {
            $run = $sync->run(SyncTrigger::Console, reason: $reason === '' ? null : $reason);
        } else {
            if ($reason === '') {
                $this->components->error('Say why you are using files instead of GEF\'s host, with --reason. It is kept with the run.');

                return self::INVALID;
            }

            try {
                $uploads = UploadedFeeds::check($this->readFiles($files, $settings), $settings, $reader, $exports);
            } catch (InvalidUpload $invalid) {
                $this->components->error($invalid->getMessage());

                return self::INVALID;
            }

            $run = $sync->execute($runs->queue(SyncTrigger::Upload, reason: $reason, uploads: $uploads));
        }

        return $this->report($run, $report);
    }

    private function report(SyncRun $run, ReconciliationReport $report): int
    {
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

        foreach ($report->build()?->summary() ?? [] as $line) {
            $this->line("  {$line}");
        }

        $this->components->info($run->status === SyncStatus::UpToDate
            ? "Already up to date: GEF's files have not changed since the last run."
            : 'Done.');

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $options  feed=path
     * @return array<string, UploadedFeedFile>
     *
     * @throws InvalidUpload
     */
    private function readFiles(array $options, GefSyncSettings $settings): array
    {
        $files = [];

        foreach ($options as $option) {
            [$feed, $path] = array_pad(explode('=', $option, 2), 2, '');

            if ($feed === '' || $path === '') {
                throw new InvalidUpload('Give each file as feed=path, such as --file=kenya=KE.xml.');
            }

            if (isset($files[$feed])) {
                throw new InvalidUpload("The {$feed} file is given twice.");
            }

            if (! is_file($path) || ! is_readable($path)) {
                throw new InvalidUpload("{$path} is not a file this command can read.");
            }

            // Checked before reading, so a huge file is never loaded.
            if ((int) filesize($path) > $settings->maxFileBytes) {
                throw new InvalidUpload(sprintf('The %s file is larger than the %s limit.', $feed, Number::fileSize($settings->maxFileBytes)));
            }

            $files[$feed] = new UploadedFeedFile(basename($path), (string) file_get_contents($path));
        }

        return $files;
    }
}
