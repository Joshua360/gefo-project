<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Console;

use App\Modules\IntegratedPlatform\Support\ModuleRegistry;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

final class CheckFrontend extends Command
{
    protected $signature = 'gef:platform-check';

    protected $description = 'Read-only check of F00-F07 frontend routes and templates';

    public function handle(): int
    {
        $issues = [];
        foreach (['gef.platform.home', 'gef.platform.module', 'gef.platform.section', 'gef.members.dashboard', 'gef.portal.home'] as $name) {
            if (! Route::has($name)) {
                $issues[] = 'Missing route: '.$name;
            }
        }
        foreach (['layout', 'home', 'module', 'section'] as $name) {
            if (! view()->exists('gef-integrated-platform::'.$name)) {
                $issues[] = 'Missing template: '.$name;
            }
        }
        foreach (ModuleRegistry::all() as $key => $module) {
            if (! count($module['sections'])) {
                $issues[] = 'No screens registered for '.$key;
            }
            foreach (array_keys($module['sections']) as $section) {
                try {
                    $path = route('gef.platform.section', ['module' => $key, 'section' => $section], false);
                    $matched = Route::getRoutes()->match(Request::create($path));
                    if ($matched->getName() !== 'gef.platform.section') {
                        $issues[] = 'Mismatched route: '.$path;
                    }
                } catch (\Throwable $error) {
                    $issues[] = 'Unresolvable screen: '.$key.'/'.$section.' ('.$error->getMessage().')';
                }
            }
            $this->line(strtoupper($key).' | '.$module['title'].' | '.count($module['sections']).' screens');
        }
        if ($issues !== []) {
            foreach ($issues as $issue) {
                $this->error($issue);
            }
            return self::FAILURE;
        }

        $this->info('PASS: '.count(ModuleRegistry::all()).' areas, '.ModuleRegistry::sectionCount().' navigable preview screens; no writes.');
        return self::SUCCESS;
    }
}
