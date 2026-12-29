<?php
namespace App\Modules\PublicPortal\Policies;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use Illuminate\Support\Facades\Gate;

final class CmsMediaAssetPolicy
{
    private function allowed(User $user): bool
    {
        if (!\App\Modules\PublicPortal\Services\Cms\CmsAccess::enabled() || !$user->exists) return false;
        $current = User::query()->find($user->getKey());
        return $current !== null && Gate::forUser($current)->allows('gef-demo-cms');
    }

    public function viewAny(User $user): bool { return $this->allowed($user); }
    public function view(User $user, CmsMediaAsset $asset): bool { return $this->allowed($user); }
    public function create(User $user): bool { return $this->allowed($user); }
    public function update(User $user, CmsMediaAsset $asset): bool { return $this->allowed($user); }
    public function delete(User $user, CmsMediaAsset $asset): bool { return $this->allowed($user); }
    public function deleteAny(User $user): bool { return false; }
    public function forceDelete(User $user, CmsMediaAsset $asset): bool { return false; }
    public function forceDeleteAny(User $user): bool { return false; }
    public function restore(User $user, CmsMediaAsset $asset): bool { return $this->allowed($user); }
    public function restoreAny(User $user): bool { return false; }
    public function replicate(User $user, CmsMediaAsset $asset): bool { return false; }
    public function reorder(User $user): bool { return false; }
}
