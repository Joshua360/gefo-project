<?php

namespace App\Modules\PublicPortal\Console;

use App\Modules\PublicPortal\Services\Cms\CmsAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only preparation check; never changes CMS permissions or publishes. */
final class CheckCmsProductionReadiness extends Command
{
    protected $signature = 'gef:cms-production-check';
    protected $description = 'Verify CMS roles, PostgreSQL and persistent media prerequisites without changing state';

    public function handle(): int
    {
        $checks = [
            'PostgreSQL connection' => DB::connection()->getDriverName() === 'pgsql',
            'CMS staff roles migration' => Schema::hasTable('cms_staff_access'),
            'CMS staff audit migration' => Schema::hasTable('cms_staff_access_events'),
            'Private persistent media mount' => CmsAccess::mediaStorageReady(),
        ];
        $publishers = Schema::hasTable('cms_staff_access')
            ? (int) DB::table('cms_staff_access')->where('role', 'publisher')->count() : 0;
        $checks['At least one CMS publisher'] = $publishers > 0;
        foreach ($checks as $name => $passed) {
            $this->line(($passed ? '[PASS] ' : '[FAIL] ').$name);
        }
        $this->line('Production admin flag: '.(config('gef_cms.production_enabled') ? 'enabled' : 'disabled'));
        $this->line('Production publication flag: '.(config('gef_cms.publication_enabled') ? 'enabled' : 'disabled'));
        $this->line('Public media flag: '.(config('gef_cms.public_media_enabled') ? 'enabled' : 'disabled'));
        $this->warn('This is a configuration prerequisite check, not a browser/security audit.');
        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
