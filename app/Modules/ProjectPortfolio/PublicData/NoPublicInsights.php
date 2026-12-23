<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Shared\Contracts\PublicInsightsService;

/** No insights are published until the dashboard and AI module (F05) is built. */
final class NoPublicInsights implements PublicInsightsService
{
    public function listPublicInsights(?string $gefId = null): array
    {
        return [];
    }
}
