<?php
namespace App\Modules\PublicPortal\Filament\Forms;

use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use Filament\Forms\Components\Select;

/** Search previously uploaded images; select stable database IDs, never paths. */
final class CmsMediaSelect
{
    public static function make(string $field = 'media_asset_id', string $label = 'Media library photograph'): Select
    {
        return Select::make($field)
            ->label($label)
            ->placeholder('Use the fallback illustration')
            ->nullable()
            ->searchable()
            ->getSearchResultsUsing(fn (string $search): array => CmsMediaAsset::query()
                ->where('title', 'ilike', '%'.$search.'%')
                ->orderByDesc('id')
                ->limit(50)
                ->get(['id', 'title', 'width', 'height'])
                ->mapWithKeys(fn (CmsMediaAsset $asset): array => [
                    (string) $asset->getKey() => $asset->title.' · '.$asset->width.'×'.$asset->height.' · #'.$asset->getKey(),
                ])->all())
            ->getOptionLabelUsing(function ($value): ?string {
                $asset = CmsMediaAsset::query()->find($value);
                return $asset && (string) $asset->getKey() === (string) $value
                    ? $asset->title.' · #'.$asset->getKey()
                    : null;
            })
            ->helperText('Optional. Search images uploaded under Media library. The fallback illustration remains available. Only published content is visible publicly.');
    }
}
