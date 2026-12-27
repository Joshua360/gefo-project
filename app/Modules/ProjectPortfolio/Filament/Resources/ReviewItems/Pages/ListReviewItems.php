<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\ReviewItems\Pages;

use App\Modules\ProjectPortfolio\Filament\Resources\ReviewItems\ReviewItemActions;
use App\Modules\ProjectPortfolio\Filament\Resources\ReviewItems\ReviewItemResource;
use Filament\Resources\Pages\ListRecords;

final class ListReviewItems extends ListRecords
{
    protected static string $resource = ReviewItemResource::class;

    protected function getHeaderActions(): array
    {
        return [ReviewItemActions::confirmFilledFromGef()];
    }

    public function getTitle(): string
    {
        return 'Review queue';
    }

    public function getSubheading(): string
    {
        return 'What the GEF sync found that needs a person, oldest first. Every decision needs a reason, and goes to the audit log. New projects stay drafts until an approver publishes them.';
    }
}
