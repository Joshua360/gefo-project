<?php

namespace App\Modules\PublicPortal\Services\Cms;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Central CMS access boundary. All production features default to disabled.
 * Local and testing retain the pre-existing GEF_DEMO_CMS_ADMINS gate.
 * Production accounts must additionally have a database-granted editor or
 * publisher role. Possessing a normal /platform session is insufficient.
 */
final class CmsAccess
{
    public static function isDevelopment(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    public static function enabled(): bool
    {
        if (self::isDevelopment()) return true;
        return app()->environment('production')
            && config('gef_cms.production_enabled', false) === true
            && self::mediaStorageReady();
    }

    public static function publicMediaEnabled(): bool
    {
        if (self::isDevelopment()) return true;
        return app()->environment('production')
            && config('gef_cms.public_media_enabled', false) === true
            && self::mediaStorageReady();
    }

    public static function canEdit(User $user): bool
    {
        if (! $user->exists || ! self::enabled()) return false;
        if (self::isDevelopment()) {
            return in_array(strtolower(trim((string) $user->email)), config('gef_demo_auth.cms_admin_emails', []), true);
        }
        return in_array(self::role($user), ['editor', 'publisher'], true);
    }

    public static function canPublish(User $user): bool
    {
        if (! self::canEdit($user)) return false;
        if (self::isDevelopment()) return true;
        return config('gef_cms.publication_enabled', false) === true
            && self::role($user) === 'publisher';
    }

    private static function role(User $user): ?string
    {
        if (! Schema::hasTable('cms_staff_access')) return null;
        $role = DB::table('cms_staff_access')->where('user_id', $user->getKey())->value('role');
        return is_string($role) ? $role : null;
    }

    public static function configuredMediaRoot(): ?string
    {
        if (self::isDevelopment()) return storage_path('app/private/gef-f06-media');
        $root = config('gef_cms.media_root');
        if (!is_string($root) || $root === '') return null;
        return rtrim($root, '/');
    }

    /**
     * No ephemeral Docker filesystem, public folder, implicit fallback, or
     * unmounted Railway volume is accepted as a production media library.
     */
    public static function mediaStorageReady(): bool
    {
        if (self::isDevelopment()) return true;
        $root = self::configuredMediaRoot();
        if ($root === null || !str_starts_with($root, '/') || str_contains($root, '..')
            || !str_ends_with($root, '/gef-f06-media') || str_contains($root, '/public/')) {
            return false;
        }
        $railway = config('gef_cms.railway_environment');
        if (is_string($railway) && $railway !== '') {
            $mount = config('gef_cms.railway_volume_mount_path');
            if (!is_string($mount) || rtrim($mount, '/') !== $root) return false;
        }
        return is_dir($root) && is_writable($root);
    }
}
