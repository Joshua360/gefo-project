<?php

namespace App\Modules\PublicPortal\Filament\Forms;

use App\Modules\PublicPortal\Services\Cms\CmsBlockContent;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use App\Modules\PublicPortal\Services\Cms\HomePageTemplate;
use App\Modules\PublicPortal\Services\Cms\PortalPageTemplates;
use App\Modules\PublicPortal\Filament\Forms\CmsBlockLabels;

/** All section styles are fixed in Blade/CSS; editors only supply validated content. */
final class CmsPageBlocks
{
    public static function make(): Builder
    {
        $heading = fn () => TextInput::make('heading')->label('Heading')->required()->maxLength(200)->live(onBlur: true);
        $eyebrow = fn () => TextInput::make('eyebrow')->label('Small heading above title')->required()->maxLength(200);
        $body = fn () => Textarea::make('body')->label('Description')->required()->maxLength(10000)->rows(3);
        $image = fn () => Select::make('image_key')->label('Fallback illustration')->options(CmsBlockContent::IMAGES)->required();
        $media = fn () => CmsMediaSelect::make('media_asset_id', 'Uploaded photograph (optional)');
        $alt = fn () => TextInput::make('image_alt')->label('Image alternative text (optional)')->maxLength(200)
            ->helperText('Recommended for accessibility; you can add it later without blocking Save.');
        $label = fn () => TextInput::make('cta_label')->label('Button label')->required()->maxLength(80);
        $target = fn () => Select::make('cta_target')->label('Button destination')->options(CmsBlockContent::TARGETS)->required();
        $visible = fn () => Toggle::make('visible')->label('Show section when published')->default(true);
        $linkLabel = fn () => TextInput::make('link_label')->label('View all link text')->required()->maxLength(200);
        $limit = fn () => TextInput::make('limit')->label('Number of cards')->integer()->minValue(1)->maxValue(6)->default(3)->required();

        $builderBlocks = [
            Block::make('home_hero')->label(fn (?array $state): string => CmsBlockLabels::display('Home · Image hero', $state))->schema([
                $eyebrow(), $heading(),
                TextInput::make('heading_line')->label('Second headline line')->required()->maxLength(200),
                TextInput::make('heading_highlight')->label('Highlighted headline ending')->required()->maxLength(200),
                $body(), $image(), $media(), $alt(), $label(), $target(),
                TextInput::make('secondary_label')->label('Secondary button label')->maxLength(80),
                Select::make('secondary_target')->label('Secondary button destination')->options(CmsBlockContent::TARGETS),
                TextInput::make('note')->label('Small footer text')->maxLength(200), $visible(),
            ]),
            Block::make('home_stats')->label(fn (?array $state): string => CmsBlockLabels::display('Home · Portfolio statistics', $state))->schema([
                $eyebrow(), $heading(), TextInput::make('note')->required()->maxLength(200),
                TextInput::make('projects_label')->required()->maxLength(200),
                TextInput::make('cycles_label')->required()->maxLength(200),
                TextInput::make('grant_label')->required()->maxLength(200),
                TextInput::make('cofinance_label')->required()->maxLength(200), $visible(),
            ]),
            Block::make('home_focus_areas')->label(fn (?array $state): string => CmsBlockLabels::display('Home · Environmental priorities', $state))->schema([
                $eyebrow(), $heading(), $body(), $linkLabel(), $visible(),
            ]),
            Block::make('home_projects')->label(fn (?array $state): string => CmsBlockLabels::display('Home · Featured project cards', $state))->schema([
                $eyebrow(), $heading(), $body(), $linkLabel(), $limit(), $visible(),
            ]),
            Block::make('home_cycles')->label(fn (?array $state): string => CmsBlockLabels::display('Home · GEF cycles banner', $state))->schema([
                $eyebrow(), $heading(), $body(), $image(), $media(), $alt(), $label(), $visible(),
            ]),
            Block::make('home_news')->label(fn (?array $state): string => CmsBlockLabels::display('Home · Latest news cards', $state))->schema([
                $eyebrow(), $heading(), $body(), $linkLabel(), $limit(), $visible(),
            ]),
            Block::make('home_resources')->label(fn (?array $state): string => CmsBlockLabels::display('Home · Public resources', $state))->schema([
                $eyebrow(), $heading(), $body(),
                TextInput::make('primary_label')->label('Documents button text')->required()->maxLength(200),
                TextInput::make('secondary_label')->label('Help button text')->required()->maxLength(200), $visible(),
            ]),
            Block::make('portal_intro')->label(fn (?array $state): string => CmsBlockLabels::display('Inner page · Photo and introduction (About/Community)', $state))->schema([
                $eyebrow(), $heading(), $body(), $image(), $media(), $alt(),
                TextInput::make('cta_label')->label('Optional button text')->maxLength(80),
                Select::make('cta_target')->label('Optional button destination')->options(CmsBlockContent::TARGETS), $visible(),
            ]),
            Block::make('portal_feature_cards')->label(fn (?array $state): string => CmsBlockLabels::display('About · Three feature cards', $state))->schema([
                $eyebrow(), $heading(),
                ...array_merge(...array_map(static fn (int $n): array => [
                    TextInput::make('card'.$n.'_title')->label('Card '.$n.' title')->required()->maxLength(200),
                    Textarea::make('card'.$n.'_body')->label('Card '.$n.' copy')->required()->maxLength(10000)->rows(2),
                ], range(1, 3))), $visible(),
            ]),
            Block::make('portal_notice')->label(fn (?array $state): string => CmsBlockLabels::display('Inner page · Information banner', $state))->schema([
                $heading(), $body(), TextInput::make('badge')->label('Optional badge')->maxLength(200),
                TextInput::make('cta_label')->label('Optional button label')->maxLength(80),
                Select::make('cta_target')->label('Optional button destination')->options(CmsBlockContent::TARGETS), $visible(),
            ]),
            Block::make('portal_cycles_grid')->label(fn (?array $state): string => CmsBlockLabels::display('GEF cycles · Live cycle cards', $state))->schema([$heading(), $visible()]),
            Block::make('portal_project_directory')->label(fn (?array $state): string => CmsBlockLabels::display('Projects · Searchable directory', $state))->schema([$heading(), $body(), $visible()]),
            Block::make('portal_news_grid')->label(fn (?array $state): string => CmsBlockLabels::display('News · Published article cards', $state))->schema([$heading(), $visible()]),
            Block::make('portal_gallery')->label(fn (?array $state): string => CmsBlockLabels::display('Gallery · Curated example grid', $state))->schema([$heading(), $body(), $visible()]),
            Block::make('portal_document_directory')->label(fn (?array $state): string => CmsBlockLabels::display('Documents · Searchable list', $state))->schema([$heading(), $visible()]),
            Block::make('portal_community_preview')->label(fn (?array $state): string => CmsBlockLabels::display('Community · Forum and poll preview', $state))->schema([
                $heading(), $body(), TextInput::make('secondary_heading')->label('Poll heading')->required()->maxLength(200),
                Textarea::make('secondary_body')->label('Poll description')->required()->maxLength(10000)->rows(2), $visible(),
            ]),
            Block::make('portal_contact_details')->label(fn (?array $state): string => CmsBlockLabels::display('Contact · Official details', $state))->schema([$heading(), $body(), $visible()]),
            Block::make('portal_enquiry_preview')->label(fn (?array $state): string => CmsBlockLabels::display('Contact · Disabled enquiry form', $state))->schema([$heading(), $body(), $visible()]),
            Block::make('hero')->label(fn (?array $state): string => CmsBlockLabels::display('Generic · Hero with image', $state))->schema([$heading(), $body(), $image(), $media(), $alt(), $label(), $target(), $visible()]),
            Block::make('text')->label(fn (?array $state): string => CmsBlockLabels::display('Generic · Rich text', $state))->schema([$heading(), CmsRichBody::make('Section content'), $visible()]),
            Block::make('image_text')->label(fn (?array $state): string => CmsBlockLabels::display('Generic · Image with text', $state))->schema([$heading(), $body(), $image(), $media(), $alt(), $visible()]),
            Block::make('featured_projects')->label(fn (?array $state): string => CmsBlockLabels::display('Generic · Project cards', $state))->schema([$heading(), $limit(), $visible()]),
            Block::make('cta')->label(fn (?array $state): string => CmsBlockLabels::display('Generic · Call to action', $state))->schema([$heading(), $body(), $label(), $target(), $visible()]),
            Block::make('youtube')->label(fn (?array $state): string => CmsBlockLabels::display('Generic · YouTube video', $state))->schema([
                $heading(), TextInput::make('youtube_url')->label('HTTPS YouTube video link')->required()->maxLength(500)
                    ->helperText('Paste a YouTube watch, short, or youtu.be link; other embeds are not allowed.'), $visible(),
            ]),
            Block::make('social_links')->label(fn (?array $state): string => CmsBlockLabels::display('Generic · Social media icons', $state))->schema([
                $heading(), $visible(),
            ]),
            Block::make('hero_text')->label(fn (?array $state): string => CmsBlockLabels::display('Generic · Text-only hero', $state))->schema([
                TextInput::make('eyebrow')->label('Small heading (optional)')->maxLength(200),
                $heading(), $body(),
                TextInput::make('cta_label')->label('Optional button text')->maxLength(80),
                Select::make('cta_target')->label('Optional button destination')->options(CmsBlockContent::TARGETS),
                $visible(),
            ]),
            Block::make('image')->label(fn (?array $state): string => CmsBlockLabels::display('Generic · Full-width image', $state))->schema([
                $heading(), $image(), $media(), $alt(),
                Textarea::make('caption')->label('Image caption (optional)')->maxLength(500)->rows(2),
                TextInput::make('credit')->label('Image credit (optional)')->maxLength(200),
                $visible(),
            ]),
            Block::make('quote')->label(fn (?array $state): string => CmsBlockLabels::display('Generic · Featured quotation', $state))->schema([
                $heading(), Textarea::make('quote')->label('Quotation')->required()->maxLength(1200)->rows(4)->live(onBlur: true),
                TextInput::make('attribution')->label('Attribution (optional)')->maxLength(200), $visible(),
            ]),
            Block::make('text_columns')->label(fn (?array $state): string => CmsBlockLabels::display('Generic · Two-column text', $state))->schema([
                $heading(),
                TextInput::make('left_heading')->label('Left column title')->required()->maxLength(200),
                Textarea::make('left_body')->label('Left column text')->required()->maxLength(5000)->rows(4),
                TextInput::make('right_heading')->label('Right column title')->required()->maxLength(200),
                Textarea::make('right_body')->label('Right column text')->required()->maxLength(5000)->rows(4),
                $visible(),
            ]),
            Block::make('feature_grid')->label(fn (?array $state): string => CmsBlockLabels::display('Generic · Three feature cards', $state))->schema([
                $heading(),
                ...array_merge(...array_map(static fn (int $n): array => [
                    TextInput::make('card'.$n.'_title')->label('Card '.$n.' title')->required()->maxLength(200),
                    Textarea::make('card'.$n.'_body')->label('Card '.$n.' description')->required()->maxLength(1000)->rows(2),
                ], range(1, 3))),
                $visible(),
            ]),
        ];

        return Builder::make('content_blocks')->label('Ordered GEF sections')
            ->reorderableWithButtons()->collapsed()
            ->addActionLabel('Add a GEF section')
            ->blocks(static function (Get $get) use ($builderBlocks): array {
                $slug = $get('slug');
                $slug = is_string($slug) ? $slug : '';
                $native = array_column(PortalPageTemplates::defaults($slug), 'type');
                if (PortalPageTemplates::keyFor($slug) !== null) {
                    $native[] = 'portal_notice';
                }
                return array_values(array_filter($builderBlocks, static function (Block $block) use ($slug, $native): bool {
                    $type = $block->getName();
                    if (in_array($type, HomePageTemplate::TYPES, true)) {
                        return $slug === 'home';
                    }
                    if (in_array($type, PortalPageTemplates::TYPES, true)) {
                        return in_array($type, $native, true);
                    }
                    return true; // Generic blocks are available on every page, including new pages.
                }));
            })->default([])->maxItems(20)->collapsible()->columnSpanFull()
            ->helperText('Each section follows the GEF design system. Rename headings to identify collapsed sections; reorder with the arrows. Save publishes for authorized CMS publishers; Save as draft keeps work private.');
    }
}
