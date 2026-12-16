<?php

namespace App\Shared;

/** Fixed, public editorial assets only; never resolves uploaded or user-supplied paths. */
final class BrandAssets
{
    public const PHOTOS = [
        'photo-home' => ['homepagebanner.avif', 'homebannerimage.avif'],
        'photo-climate-action' => ['climate-action.jpg'],
        'photo-climate-action-2' => ['climate-action2.jpg'],
        'photo-knowledge' => ['environmental-kniwledge.jpg'],
        'photo-land' => ['landrestoration.jpg'],
        'photo-portfolio' => ['portfolio.jpg'],
        'photo-solar' => ['solarpwer.jpg'],
        'photo-stories' => ['stories.jpg'],
        'photo-sustainability' => ['sustainability.jpg'],
        'photo-water' => ['watermangt.jpg'],
    ];

    private const FALLBACKS = [
        'photo-home' => 'landscape', 'photo-climate-action' => 'climate',
        'photo-climate-action-2' => 'climate', 'photo-knowledge' => 'forest',
        'photo-land' => 'land', 'photo-portfolio' => 'landscape',
        'photo-solar' => 'climate', 'photo-stories' => 'forest',
        'photo-sustainability' => 'landscape', 'photo-water' => 'waters',
    ];

    public static function logo(): ?string
    {
        return is_file(public_path('img/gef.png')) ? asset('img/gef.png') : null;
    }

    public static function favicon(): string
    {
        return is_file(public_path('img/favicon.png')) ? asset('img/favicon.png') : asset('favicon.ico');
    }

    public static function photoAvailable(string $key): bool
    {
        foreach (self::PHOTOS[$key] ?? [] as $filename) {
            if (is_file(public_path('img/'.$filename))) return true;
        }
        return false;
    }

    public static function image(string $key): string
    {
        foreach (self::PHOTOS[$key] ?? [] as $filename) {
            if (is_file(public_path('img/'.$filename))) return asset('img/'.$filename);
        }
        $fallback = self::FALLBACKS[$key] ?? (in_array($key, ['landscape','forest','climate','waters','land','community','circular'], true) ? $key : 'landscape');
        return asset('gef-portal-preview/images/'.$fallback.'.svg');
    }

    public static function projectImage(string $focal): string
    {
        return match ($focal) {
            'Biodiversity' => 'photo-stories', 'Climate Change' => 'photo-solar',
            'International Waters' => 'photo-water', 'Land Degradation' => 'photo-land',
            'Chemicals & Waste' => 'circular', default => 'photo-sustainability',
        };
    }

    public static function articleImage(string $slug): string
    {
        return match ($slug) {
            'field-stories-preview' => 'photo-stories',
            'knowledge-sharing-preview' => 'photo-knowledge',
            'portfolio-briefing-preview' => 'photo-portfolio',
            default => 'photo-sustainability',
        };
    }
}
