<?php

namespace App\Modules\PublicPortal\Filament\Widgets;

use App\Modules\PublicPortal\Filament\Resources\CmsActivityLogs\CmsActivityLogResource;
use App\Modules\PublicPortal\Filament\Resources\CmsArticles\CmsArticleResource;
use App\Modules\PublicPortal\Filament\Resources\CmsBanners\CmsBannerResource;
use App\Modules\PublicPortal\Filament\Resources\CmsCategories\CmsCategoryResource;
use App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets\CmsMediaAssetResource;
use App\Modules\PublicPortal\Filament\Resources\CmsMenus\CmsMenuResource;
use App\Modules\PublicPortal\Filament\Resources\CmsPages\CmsPageResource;
use App\Modules\PublicPortal\Filament\Resources\CmsSettings\CmsSettingResource;
use App\Modules\PublicPortal\Services\Cms\CmsAuditEntry;
use Filament\Widgets\Widget;

final class EditorialOverview extends Widget
{
    protected string $view = 'filament.admin.overview';
    protected int | string | array $columnSpan = 'full';
    protected static ?bool $isLazyLoaded = false;

    protected function getViewData(): array
    {
        $metrics = [];
        foreach ([
            [CmsPageResource::class, 'Website pages', 'heroicon-o-document-text', 'green'],
            [CmsArticleResource::class, 'News articles', 'heroicon-o-newspaper', 'blue'],
            [CmsMediaAssetResource::class, 'Media images', 'heroicon-o-photo', 'amber'],
            [CmsBannerResource::class, 'Homepage banners', 'heroicon-o-rectangle-group', 'teal'],
        ] as [$resource, $label, $icon, $tone]) {
            if (! $resource::canAccess()) {
                continue;
            }
            $total = $resource::getEloquentQuery()->count();
            $detail = match ($resource) {
                CmsPageResource::class, CmsArticleResource::class => number_format($resource::getEloquentQuery()->published()->count()).' currently published',
                CmsMediaAssetResource::class => 'Privately stored images',
                default => 'Saved banner records',
            };
            $metrics[] = ['label' => $label, 'total' => $total, 'detail' => $detail, 'icon' => $icon, 'tone' => $tone, 'url' => $resource::getUrl('index', panel: 'admin')];
        }

        $links = [];
        foreach ([
            [CmsPageResource::class, 'Website pages', 'Create and revise structured pages.', 'heroicon-o-document-text'],
            [CmsArticleResource::class, 'News articles', 'Write and manage editorial updates.', 'heroicon-o-newspaper'],
            [CmsCategoryResource::class, 'News categories', 'Organise the news collection.', 'heroicon-o-tag'],
            [CmsMediaAssetResource::class, 'Media library', 'Browse privately stored images.', 'heroicon-o-photo'],
            [CmsBannerResource::class, 'Homepage banners', 'Maintain homepage featured content.', 'heroicon-o-rectangle-group'],
            [CmsMenuResource::class, 'Navigation menus', 'Configure website navigation.', 'heroicon-o-bars-3'],
            [CmsSettingResource::class, 'Website settings', 'Maintain identity and contact information.', 'heroicon-o-cog-6-tooth'],
        ] as [$resource, $label, $description, $icon]) {
            if ($resource::canAccess()) {
                $links[] = ['label' => $label, 'description' => $description, 'icon' => $icon, 'url' => $resource::getUrl('index', panel: 'admin')];
            }
        }

        $quickActions = [];
        foreach ([[CmsPageResource::class, 'New page'], [CmsArticleResource::class, 'New article']] as [$resource, $label]) {
            if ($resource::canCreate()) {
                $quickActions[] = ['label' => $label, 'url' => $resource::getUrl('create', panel: 'admin')];
            }
        }

        $auditUrl = null;
        $activity = collect();
        if (CmsActivityLogResource::canAccess()) {
            $auditUrl = CmsActivityLogResource::getUrl('index', panel: 'admin');
            $activity = CmsActivityLogResource::getEloquentQuery()->orderByDesc('cms_activity_logs.id')->limit(6)->get()
                ->filter(fn ($record): bool => CmsActivityLogResource::canView($record))
                ->map(fn ($record): array => [
                    'action' => CmsAuditEntry::actions()[$record->action] ?? $record->action,
                    'subject' => CmsAuditEntry::label($record),
                    'time' => $record->created_at?->format('d M Y, H:i'),
                ]);
        }

        return compact('metrics', 'links', 'quickActions', 'activity', 'auditUrl');
    }
}
