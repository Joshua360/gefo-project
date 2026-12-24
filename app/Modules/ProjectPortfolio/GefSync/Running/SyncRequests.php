<?php

namespace App\Modules\ProjectPortfolio\GefSync\Running;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\SyncCoolingDown;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Uploads\UploadedFeeds;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Bus\Dispatcher;
use InvalidArgumentException;

/**
 * What staff can ask of the sync: "Fetch latest from GEF", a retry of a
 * failed run, and uploading GEF's files when GEF's host and IATI's copy are
 * both down. Each checks the user's permission, records the run, writes the
 * audit log and queues the run for a worker. The GEF sync screen calls these;
 * nothing here runs a sync in the request.
 */
final readonly class SyncRequests
{
    public function __construct(
        private SyncRuns $runs,
        private GefSyncSettings $settings,
        private Gate $gate,
        private Dispatcher $bus,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws AuthorizationException without the sync.fetch permission
     * @throws SyncCoolingDown when GEF's files were fetched less than the cooldown ago (O7)
     */
    public function fetchNow(User $user, ?string $reason = null): SyncRun
    {
        $this->gate->forUser($user)->authorize(Permission::SyncFetch->value);
        $this->checkCooldown();

        $run = $this->runs->queue(SyncTrigger::Manual, $user, $reason);
        $this->audit->record(AuditEvent::GefFetchRequested, $run, ['reason' => $run->reason], $user);

        return $this->dispatch($run);
    }

    /**
     * SA3: a failed run is retried as a new fetch, so the failed run stays as
     * it was. The cooldown applies, as to any fetch. A failed upload is not
     * retried here: the approver uploads the files again.
     *
     * @throws AuthorizationException without the sync.fetch permission
     * @throws SyncCoolingDown when GEF's files were fetched less than the cooldown ago (O7)
     * @throws InvalidArgumentException when the run didn't fail, or was an upload
     */
    public function retry(User $user, SyncRun $failed): SyncRun
    {
        $this->gate->forUser($user)->authorize(Permission::SyncFetch->value);

        if (! $failed->isRetryable()) {
            throw new InvalidArgumentException("Sync run #{$failed->id} can't be retried: only a failed fetch can.");
        }

        $this->checkCooldown();

        $run = $this->runs->queue(SyncTrigger::Manual, $user, "Retry of run #{$failed->id}");
        $this->audit->record(AuditEvent::GefFetchRequested, $run, ['retry_of' => "run #{$failed->id}"], $user);

        return $this->dispatch($run);
    }

    /**
     * An upload doesn't contact GEF, so it has no cooldown. Every upload
     * raises an alert, so the super admins see each one.
     *
     * @throws AuthorizationException without the sync.upload_file permission
     */
    public function upload(User $user, UploadedFeeds $files, string $reason): SyncRun
    {
        $this->gate->forUser($user)->authorize(Permission::SyncUploadFile->value);

        $run = $this->runs->queue(SyncTrigger::Upload, $user, $reason, $files);
        $this->audit->record(AuditEvent::GefFilesUploaded, $run, [
            'reason' => $run->reason,
            'files' => array_map(
                static fn (string $feed): string => sprintf(
                    '%s: %s (%d bytes, SHA-256 %s)',
                    $feed,
                    $files->files[$feed]->name ?: 'no name',
                    strlen($files->files[$feed]->contents),
                    hash('sha256', $files->files[$feed]->contents),
                ),
                array_keys($files->files),
            ),
        ], $user);

        return $this->dispatch($run);
    }

    /**
     * When staff may next fetch from GEF: null when they may now. The
     * cooldown counts from the last run that contacted GEF, whoever started
     * it; uploads don't count.
     */
    public function nextFetchAt(): ?CarbonImmutable
    {
        $latest = SyncRun::query()
            ->where('trigger', '!=', SyncTrigger::Upload->value)
            ->latest('id')
            ->first();

        $availableAt = $latest?->created_at?->toImmutable()->addMinutes($this->settings->manualCooldownMinutes);

        return $availableAt !== null && $availableAt->isFuture() ? $availableAt : null;
    }

    private function checkCooldown(): void
    {
        $availableAt = $this->nextFetchAt();

        if ($availableAt !== null) {
            throw new SyncCoolingDown($availableAt, sprintf(
                "GEF's files were fetched a few minutes ago. To spare GEF's server, you can fetch again at %s.",
                $availableAt->setTimezone($this->settings->timezone)->format('H:i'),
            ));
        }
    }

    private function dispatch(SyncRun $run): SyncRun
    {
        $this->bus->dispatch(new RunGefSync($run->id, $this->settings->jobTimeoutSeconds));

        return $run->refresh();
    }
}
