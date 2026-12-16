<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsArticles\Pages;

use App\Modules\PublicPortal\Filament\Resources\CmsArticles\CmsArticleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListCmsArticles extends ListRecords
{
    protected static string $resource = CmsArticleResource::class;

    public function getSubheading(): string
    {
        return 'Manage editorial news, article drafts and publication history.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New article')];
    }
}
