<?php
namespace App\Modules\PublicPortal\Policies;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsBanner;
use Illuminate\Support\Facades\Gate;

final class CmsBannerPolicy
{
    private function allowed(User $user): bool
    {
        if (! \App\Modules\PublicPortal\Services\Cms\CmsAccess::enabled() || ! $user->exists) {
            return false;
        }
        $current = User::query()->find($user->getKey());
        return $current !== null && Gate::forUser($current)->allows('gef-demo-cms');
    }

    public function viewAny(User $user): bool { return $this->allowed($user); }
    public function view(User $user, CmsBanner $banner): bool { return $this->allowed($user); }
    public function create(User $user): bool { return $this->allowed($user); }
    public function update(User $user, CmsBanner $banner): bool { return $this->allowed($user); }
    public function delete(User $user, CmsBanner $banner): bool { return false; }
    public function deleteAny(User $user): bool { return false; }
    public function forceDelete(User $user, CmsBanner $banner): bool { return false; }
    public function forceDeleteAny(User $user): bool { return false; }
    public function restore(User $user, CmsBanner $banner): bool { return false; }
    public function restoreAny(User $user): bool { return false; }
    public function replicate(User $user, CmsBanner $banner): bool { return false; }
    public function reorder(User $user): bool { return false; }
}
