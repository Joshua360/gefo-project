<?php

namespace App\Modules\PublicPortal\Services\Cms;

/**
 * The approved GEF homepage structure. New versions are deliberately opt-in:
 * legacy published revisions continue rendering with the existing Blade layout.
 */
final class HomePageTemplate
{
    public const KEY = 'home_v1';

    public const TYPES = [
        'home_hero', 'home_stats', 'home_focus_areas', 'home_projects',
        'home_cycles', 'home_news', 'home_resources',
    ];

    public static function defaults(): array
    {
        return [
            ['type' => 'home_hero', 'data' => [
                'eyebrow' => 'ENVIRONMENTAL PROJECTS · KENYA',
                'heading' => 'Investing in a',
                'heading_line' => 'sustainable',
                'heading_highlight' => 'future.',
                'body' => 'Explore Kenya’s GEF project portfolio, environmental priorities, investments and progress through one integrated national platform.',
                'image_key' => 'photo-sustainability', 'image_alt' => 'Illustrative sustainable landscape',
                'cta_label' => 'Explore projects', 'cta_target' => 'projects',
                'secondary_label' => 'About the portal', 'secondary_target' => 'about',
                'note' => 'One platform. Shared information. Public access.', 'visible' => true,
            ]],
            ['type' => 'home_stats', 'data' => [
                'eyebrow' => 'AT A GLANCE', 'heading' => 'Portfolio in numbers', 'note' => 'Illustrative figures',
                'projects_label' => 'Projects in sample', 'cycles_label' => 'Cycles represented',
                'grant_label' => 'GEF grant · USD', 'cofinance_label' => 'Co-financing · USD', 'visible' => true,
            ]],
            ['type' => 'home_focus_areas', 'data' => [
                'eyebrow' => 'OUR ENVIRONMENTAL PRIORITIES', 'heading' => 'Focus areas',
                'body' => 'Explore projects by their environmental theme.',
                'link_label' => 'Explore all projects', 'visible' => true,
            ]],
            ['type' => 'home_projects', 'data' => [
                'eyebrow' => 'PROJECT PORTFOLIO', 'heading' => 'Discover the projects',
                'body' => 'Illustrative records showing the future project discovery experience.',
                'link_label' => 'View all projects', 'limit' => 3, 'visible' => true,
            ]],
            ['type' => 'home_cycles', 'data' => [
                'eyebrow' => 'PROJECT CYCLES', 'heading' => 'Follow the portfolio across GEF cycles.',
                'body' => 'Explore the eight cycle labels in the implementation plan, and the project information available in each.',
                'image_key' => 'photo-sustainability', 'image_alt' => 'Illustrative environmental landscape',
                'cta_label' => 'Browse cycles', 'visible' => true,
            ]],
            ['type' => 'home_news', 'data' => [
                'eyebrow' => 'LATEST FROM THE PLATFORM', 'heading' => 'News & media',
                'body' => 'Preview of programme updates, stories and announcements.',
                'link_label' => 'All news', 'limit' => 3, 'visible' => true,
            ]],
            ['type' => 'home_resources', 'data' => [
                'eyebrow' => 'PUBLIC RESOURCES', 'heading' => 'Information at your fingertips',
                'body' => 'Find project records, report metadata and help navigating the portal.',
                'primary_label' => 'Browse documents', 'secondary_label' => 'Get help', 'visible' => true,
            ]],
        ];
    }

    /** Keep old CMS blocks in their historical position: after the homepage hero. */
    public static function forEditor(array $legacyBlocks): array
    {
        foreach ($legacyBlocks as $block) {
            if (in_array($block['type'] ?? null, self::TYPES, true)) {
                return $legacyBlocks;
            }
        }

        $defaults = self::defaults();
        return [$defaults[0], ...$legacyBlocks, ...array_slice($defaults, 1)];
    }
}
