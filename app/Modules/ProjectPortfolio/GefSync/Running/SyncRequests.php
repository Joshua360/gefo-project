<?php

namespace App\Modules\ProjectPortfolio\GefSync\Running;

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\SyncCoolingDown;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Uploads\UploadedFeeds;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Bus\Dispatcher;

/**
 * What staff can ask of the sync: "Fetch latest from GEF", and uploading
 * GEF's files when GEF's host and IATI's copy are both down. Each checks the
 * user's permission, records the run and queues it for a worker. The clerk
 * sync screen (step 6) calls these; nothing here runs a sync in the request.
 */
final readonly class SyncRequests
{
    public function __construct(
        private SyncRuns $runs,
        private GefSyncSettings $settings,
        private Gate $gate,
        private Dispatcher $bus,
    ) {}

    /**
     * @throws AuthorizationException without the sync.fetch permission
     * @throws SyncCoolingDown when GEF's files were fetched less than the cooldown ago (O7)
     */
    public function fetchNow(User $user, ?string $reason = null): SyncRun
    {
        $this->gate->forUser($user)->authorize(Permission::SyncFetch->value);
        $this->checkCooldown();

        return $this->dispatch($this->runs->queue(SyncTrigger::Manual, $user, $reason));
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

        return $this->dispatch($this->runs->queue(SyncTrigger::Upload, $user, $reason, $files));
    }

    private function checkCooldown(): void
    {
        $latest = SyncRun::query()
            ->where('trigger', '!=', SyncTrigger::Upload->value)
            ->latest('id')
            ->first();

        $availableAt = $latest?->created_at?->toImmutable()->addMinutes($this->settings->manualCooldownMinutes);

        if ($availableAt !== null && $availableAt->isFuture()) {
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
