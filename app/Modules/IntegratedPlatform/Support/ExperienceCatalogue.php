<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Support;

use App\Modules\IntegratedPlatform\Support\Experience\DocumentsPreview;
use App\Modules\IntegratedPlatform\Support\Experience\WorkflowPreview;
use App\Modules\IntegratedPlatform\Support\Experience\IntelligencePreview;
use App\Modules\IntegratedPlatform\Support\Experience\MonitoringPreview;
use App\Modules\IntegratedPlatform\Support\Experience\ProjectPortfolioPreview;

/**
 * Frontend-only presentation data for S02-S04.
 * Returning fixtures rather than reading production project / document tables is deliberate.
 */
final class ExperienceCatalogue
{
    private static function source(string $module): string
    {
        return match ($module) {
            'f01' => ProjectPortfolioPreview::class,
            'f02' => MonitoringPreview::class,
            'f03' => DocumentsPreview::class,
            'f04' => WorkflowPreview::class,
            'f05' => IntelligencePreview::class,
            default => throw new \InvalidArgumentException('Unsupported experience module'),
        };
    }

    public static function supports(string $module): bool
    {
        return in_array($module, ['f01', 'f02', 'f03', 'f04', 'f05'], true);
    }

    public static function dashboard(string $module): array
    {
        return self::source($module)::dashboard();
    }

    public static function screen(string $module, string $section): array
    {
        $screen = self::source($module)::screens()[$section] ?? null;
        if (! is_array($screen)) {
            throw new \InvalidArgumentException('Unknown experience section');
        }

        return $screen;
    }

    public static function record(array $screen, mixed $recordCode): ?array
    {
        if (! is_string($recordCode) || ! preg_match('/^DEMO-[A-Z0-9-]{1,30}$/D', $recordCode)) {
            return null;
        }

        $detail = $screen['details'][$recordCode] ?? null;
        if (! is_array($detail)) {
            return null;
        }

        return ['code' => $recordCode] + $detail;
    }
}
