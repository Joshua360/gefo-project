<?php

namespace App\Modules\ProjectPortfolio\GefSync\Console;

use App\Modules\ProjectPortfolio\GefSync\Reconciliation\ReconciledProject;
use App\Modules\ProjectPortfolio\GefSync\Reconciliation\ReconciliationReport;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Prints the reconciliation report: where the portal and GEF's feed differ. */
final class ReconciliationCommand extends Command
{
    protected $signature = 'gef:reconciliation {--csv : Print CSV for a spreadsheet instead of tables}';

    protected $description = "List the projects that differ between the portal and GEF's feed (F01)";

    private const array HEADERS = ['GEF ID', 'Title', 'Source', 'Visibility', 'Note'];

    public function handle(ReconciliationReport $report): int
    {
        $reconciliation = $report->build();

        if ($reconciliation === null) {
            $this->components->error("No successful run has read all of GEF's files yet. Run php artisan gef:sync first.");

            return self::FAILURE;
        }

        $sections = [
            'not_in_feed' => ["In the portal but not in GEF's feed", $reconciliation->notInFeed],
            'awaiting_clerk' => ["New in GEF's feed, waiting for a clerk", $reconciliation->awaitingClerk],
            'not_in_portal' => ["In GEF's feed but not in the portal", $reconciliation->notInPortal],
        ];

        if ($this->option('csv')) {
            $this->writeCsv($sections);

            return self::SUCCESS;
        }

        foreach ($reconciliation->files as $feed => $file) {
            $this->components->twoColumnDetail(
                "The {$feed} file",
                sprintf('generated %s, read by run #%d', $file->generated_at?->toDateTimeString() ?? 'on an unknown date', $file->sync_run_id),
            );
        }

        foreach ($reconciliation->summary() as $line) {
            $this->line("  {$line}");
        }

        foreach ($sections as [$title, $projects]) {
            if ($projects === []) {
                continue;
            }

            $this->newLine();
            $this->components->info($title);
            $this->table(self::HEADERS, array_map(static fn (ReconciledProject $project): array => [
                $project->gefProjectId,
                Str::limit((string) $project->title, 60),
                (string) $project->source,
                (string) $project->visibility,
                $project->note,
            ], $projects));
        }

        return self::SUCCESS;
    }

    /** @param  array<string, array{0: string, 1: list<ReconciledProject>}>  $sections */
    private function writeCsv(array $sections): void
    {
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            return;
        }

        fputcsv($stream, ['Section', ...self::HEADERS], ',', '"', '');

        foreach ($sections as $section => [, $projects]) {
            foreach ($projects as $project) {
                fputcsv($stream, array_map(self::cell(...), [
                    $section,
                    $project->gefProjectId,
                    $project->title,
                    $project->source,
                    $project->visibility,
                    $project->note,
                ]), ',', '"', '');
            }
        }

        rewind($stream);
        $this->output->write((string) stream_get_contents($stream));
        fclose($stream);
    }

    /** Titles come from GEF's feed: a leading =, +, - or @ would run as a formula in a spreadsheet. */
    private static function cell(?string $value): string
    {
        $value ??= '';

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
