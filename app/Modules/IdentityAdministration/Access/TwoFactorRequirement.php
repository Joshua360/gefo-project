<?php

namespace App\Modules\IdentityAdministration\Access;

use App\Models\User;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;

/**
 * Two-factor is required for every staff member (ST1). The only exception is a
 * developer's own machine: GEF_LOCAL_SKIP_TWO_FACTOR=true, honoured only where
 * APP_ENV=local (step 5, decision 4).
 */
final class TwoFactorRequirement
{
    public function __construct(
        private readonly Application $app,
        private readonly Repository $config,
    ) {}

    public function isRequired(): bool
    {
        return ! ($this->app->environment('local') && $this->config->get('gef_staff.local_skip_two_factor') === true);
    }

    public function isMetBy(User $user): bool
    {
        return ! $this->isRequired() || $user->hasTwoFactor();
    }
}
