<?php
namespace App\Modules\PublicPortal\Filament\Forms;

use App\Modules\PublicPortal\Services\Cms\CmsBlockContent;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;

final class CmsPageBlocks
{
    public static function make(): Builder
    {
        $heading = fn () => TextInput::make('heading')->required()->maxLength(200);
        $body = fn () => Textarea::make('body')->required()->maxLength(10000)->rows(4);
        $image = fn () => Select::make('image_key')->label('Fallback illustration')->options(CmsBlockContent::IMAGES)->required();
        $media = fn () => CmsMediaSelect::make('media_asset_id', 'Uploaded photograph');
        $alt = fn () => TextInput::make('image_alt')->label('Image alternative text')->required()->maxLength(200);
        $label = fn () => TextInput::make('cta_label')->label('Button label')->required()->maxLength(80);
        $target = fn () => Select::make('cta_target')->label('Button destination')->options(CmsBlockContent::TARGETS)->required();
        $visible = fn () => Toggle::make('visible')->label('Include when published')->default(true);
        return Builder::make('content_blocks')->label('Visual content sections')->blocks([
            Block::make('hero')->label('Hero / introduction')->schema([$heading(), $body(), $image(), $media(), $alt(), $label(), $target(), $visible()]),
            Block::make('text')->label('Rich text')->schema([$heading(), CmsRichBody::make('Section content'), $visible()]),
            Block::make('image_text')->label('Image and text')->schema([$heading(), $body(), $image(), $media(), $alt(), $visible()]),
            Block::make('featured_projects')->label('Featured projects')->schema([$heading(), TextInput::make('limit')->label('Number of projects')->integer()->minValue(1)->maxValue(6)->default(3)->required(), $visible()]),
            Block::make('cta')->label('Call to action')->schema([$heading(), $body(), $label(), $target(), $visible()]),
        ])->default([])->maxItems(20)->collapsible()->columnSpanFull()
            ->helperText('Add, remove or drag sections into order. Save to create a private revision. Featured projects are a placeholder until public integration.');
    }
}
