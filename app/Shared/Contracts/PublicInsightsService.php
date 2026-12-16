<?php

namespace App\Shared\Contracts;

use App\Shared\DTOs\PublicInsightData;

interface PublicInsightsService
{
    /** @return list<PublicInsightData> Only reviewed and published insights. */
    public function listPublicInsights(?string $gefId = null): array;
}
