<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Support;

use App\Modules\IntegratedPlatform\Support\Experience\IdentityPreview;
use App\Modules\IntegratedPlatform\Support\Experience\PortalGatewayPreview;

/** Frontend-only route targets and synthetic presentation data. No database reads. */
final class UnifiedFrontendCatalogue
{
    private static function source(string $module): string
    {
        return match ($module) {
            'f06' => PortalGatewayPreview::class,
            'f07' => IdentityPreview::class,
            default => throw new \InvalidArgumentException('Unsupported module'),
        };
    }

    public static function supports(string $module): bool
    {
        return in_array($module, ['f06', 'f07'], true);
    }

    public static function dashboard(string $module): array
    {
        return self::source($module)::dashboard();
    }

    public static function screen(string $module, string $section): array
    {
        $data = self::source($module)::screens()[$section] ?? null;
        if (! is_array($data)) {
            throw new \InvalidArgumentException('Unknown module screen');
        }

        return $data;
    }

    public static function record(array $screen, mixed $recordCode): ?array
    {
        if (! is_string($recordCode) || ! preg_match('/^DEMO-[A-Z0-9-]{1,30}$/D', $recordCode)) {
            return null;
        }

        $record = $screen['details'][$recordCode] ?? null;
        if (! is_array($record)) {
            return null;
        }

        return ['code' => $recordCode] + $record;
    }
}
