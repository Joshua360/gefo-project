<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns;

use App\Models\User;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExports;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportSource;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidUpload;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\SyncCoolingDown;
use App\Modules\ProjectPortfolio\GefSync\Feed\FeedLabel;
use App\Modules\ProjectPortfolio\GefSync\Feed\FeedSource;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Parsing\IatiFeedReader;
use App\Modules\ProjectPortfolio\GefSync\Running\SyncRequests;
use App\Modules\ProjectPortfolio\GefSync\Running\SyncRuns;
use App\Modules\ProjectPortfolio\GefSync\Uploads\UploadedFeedFile;
use App\Modules\ProjectPortfolio\GefSync\Uploads\UploadedFeeds;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Group;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The GEF sync screen's buttons. Each asks SyncRunPolicy first, then calls
 * SyncRequests, which checks the permission again, records the run, writes
 * the audit log and queues the run. A refusal is shown and changes nothing.
 */
final class SyncRunActions
{
    public static function fetch(): Action
    {
        return Action::make('fetch')
            ->label(fn (): string => self::fetchState()['label'])
            ->tooltip(fn (): ?string => self::fetchState()['why'])
            ->disabled(fn (): bool => self::fetchState()['why'] !== null)
            ->icon('heroicon-o-arrow-path')
            ->authorize('fetch', SyncRun::class)
            ->modalHeading('Fetch the latest data from GEF?')
            ->modalDescription('A queue worker downloads GEF’s files, usually within a minute or two, and applies what changed by the review rules. You get an email when it finishes.')
            ->schema([
                Textarea::make('reason')
                    ->label('Reason (optional)')
                    ->rows(2)
                    ->maxLength(SyncRun::MAX_REASON_LENGTH),
            ])
            ->modalSubmitActionLabel('Fetch now')
            ->action(function (array $data, Action $action): void {
                $reason = is_string($data['reason'] ?? null) ? $data['reason'] : null;
                $run = self::attempt($action, fn (): SyncRun => app(SyncRequests::class)->fetchNow(self::actor(), $reason));

                if ($run instanceof SyncRun) {
                    self::queued($run, 'Fetch queued');
                }
            });
    }

    public static function retry(): Action
    {
        return Action::make('retry')
            ->label('Retry')
            ->icon('heroicon-o-arrow-path')
            ->authorize('retry')
            ->requiresConfirmation()
            ->modalHeading(fn (SyncRun $record): string => "Retry run #{$record->id}?")
            ->modalDescription('A new run fetches GEF’s files again. This run stays as it is, with its error.')
            ->modalSubmitActionLabel('Retry')
            ->action(function (SyncRun $record, Action $action): void {
                $run = self::attempt($action, fn (): SyncRun => app(SyncRequests::class)->retry(self::actor(), $record));

                if ($run instanceof SyncRun) {
                    self::queued($run, 'Retry queued');
                }
            });
    }

    public static function upload(): Action
    {
        $settings = app(GefSyncSettings::class);

        return Action::make('upload')
            ->label('Upload GEF’s files')
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->authorize('upload', SyncRun::class)
            ->modalHeading('Upload GEF’s files')
            ->modalDescription('Only when a source has been down: GEF’s host and IATI’s copy for an IATI file, or gef.org for the project database export. Download the file in a browser, then upload it here; the run downloads the files you don’t upload, as usual. The files go through the same checks and review rules as a fetch, and the super admins are told.')
            ->schema([
                Group::make([
                    ...array_map(
                        static fn (FeedSource $feed): FileUpload => self::uploadField($feed->key, $settings)
                            ->helperText("GEF publishes it at {$feed->url}"),
                        $settings->feeds,
                    ),
                    self::uploadField(DatabaseExportSource::KEY, $settings)
                        ->helperText('On gef.org’s project database page, with no filters, choose Download CSV.'),
                ])->statePath('files'),
                Textarea::make('reason')
                    ->label('Reason')
                    ->helperText('Kept with the run, for example “GEF and IATI down since Monday”.')
                    ->required()
                    ->rows(2)
                    ->maxLength(SyncRun::MAX_REASON_LENGTH),
            ])
            ->modalSubmitActionLabel('Upload and sync')
            ->action(function (array $data, Action $action) use ($settings): void {
                $uploads = self::uploads($data['files'] ?? []);
                $run = self::attempt($action, function () use ($uploads, $data, $settings): SyncRun {
                    $files = UploadedFeeds::check(array_map(
                        static fn (TemporaryUploadedFile $upload): UploadedFeedFile => new UploadedFeedFile($upload->getClientOriginalName(), (string) $upload->get()),
                        $uploads,
                    ), $settings, app(IatiFeedReader::class), app(DatabaseExports::class));

                    return app(SyncRequests::class)->upload(self::actor(), $files, is_string($data['reason'] ?? null) ? $data['reason'] : '');
                });

                if ($run instanceof SyncRun) {
                    // The run keeps its own copy. Refused files stay, so the approver can replace just the wrong one.
                    foreach ($uploads as $upload) {
                        $upload->delete();
                    }

                    self::queued($run, 'Upload queued');
                }
            });
    }

    /** One file's field: optional, since the run downloads what isn't uploaded. */
    private static function uploadField(string $feed, GefSyncSettings $settings): FileUpload
    {
        return FileUpload::make($feed)
            ->label(FeedLabel::of($feed))
            // Read here and kept with the run; never stored as a file or served.
            ->storeFiles(false)
            ->maxSize((int) ceil($settings->maxFileBytes / 1024));
    }

    /**
     * What the fetch button says, and why it is off if it is: a run already
     * waiting or going (DC1), or the cooldown between fetches (O7).
     *
     * @return array{label: string, why: ?string}
     */
    private static function fetchState(): array
    {
        $timezone = SyncRunResource::displayTimezone();
        $active = app(SyncRuns::class)->active();

        if ($active !== null) {
            return $active->status === SyncStatus::Running
                ? ['label' => 'Running since '.$active->started_at?->setTimezone($timezone)->format('H:i'), 'why' => "Run #{$active->id} is fetching from GEF now."]
                : ['label' => 'Queued at '.$active->created_at?->setTimezone($timezone)->format('H:i'), 'why' => "Run #{$active->id} is waiting for the queue worker."];
        }

        $next = app(SyncRequests::class)->nextFetchAt();

        if ($next !== null) {
            return ['label' => 'Next fetch at '.$next->setTimezone($timezone)->format('H:i'), 'why' => 'To spare GEF’s server, staff fetch at most once every '.app(GefSyncSettings::class)->manualCooldownMinutes.' minutes.'];
        }

        return ['label' => 'Fetch latest from GEF', 'why' => null];
    }

    /**
     * The file in the form for each feed, as Livewire holds it until the
     * upload is accepted.
     *
     * @return array<string, TemporaryUploadedFile>
     */
    private static function uploads(mixed $state): array
    {
        $uploads = [];

        foreach (is_array($state) ? $state : [] as $feed => $upload) {
            $upload = is_array($upload) ? reset($upload) : $upload;

            if (is_string($feed) && $upload instanceof TemporaryUploadedFile) {
                $uploads[$feed] = $upload;
            }
        }

        return $uploads;
    }

    private static function queued(SyncRun $run, string $title): void
    {
        Notification::make()
            ->success()
            ->title("{$title} as run #{$run->id}.")
            ->body('You get an email when it finishes.')
            ->send();
    }

    /**
     * Runs a request; on a refusal, says why and keeps the window open.
     *
     * @param  Closure(): SyncRun  $request
     */
    private static function attempt(Action $action, Closure $request): ?SyncRun
    {
        try {
            return $request();
        } catch (SyncCoolingDown|InvalidUpload $refusal) {
            Notification::make()->danger()->title($refusal->getMessage())->send();
            $action->halt();

            return null;
        }
    }

    private static function actor(): User
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User) {
            throw new AuthorizationException;
        }

        return $user;
    }
}
