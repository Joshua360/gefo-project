<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Http\Controllers;

use App\Modules\IntegratedPlatform\Support\ModuleRegistry;
use App\Modules\IntegratedPlatform\Support\ExperienceCatalogue;
use App\Modules\IntegratedPlatform\Support\UnifiedFrontendCatalogue;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class WorkspaceController
{
    public function home(Request $request): Response
    {
        return $this->render('home', $request, 'f00');
    }

    public function module(Request $request, string $module): Response
    {
        // The canonical F00 dashboard is /platform.
        if ($module === 'f00') {
            return $this->home($request);
        }

        return $this->render('module', $request, $module);
    }

    public function section(Request $request, string $module, string $section): Response
    {
        $definition = ModuleRegistry::find($module);
        abort_if($definition === null || ! isset($definition['sections'][$section]), 404);
        // Planning/TOR screens are reserved for the internal demonstration administrator.
        if ($module === 'f00') {
            abort_unless(Gate::allows('gef-demo-cms'), 403);
        }

        return $this->render('section', $request, $module, $section);
    }

    private function render(string $view, Request $request, string $activeModule, ?string $activeSection = null): Response
    {
        // abort_unless(app()->environment(['local', 'testing']), 404);

        $module = ModuleRegistry::find($activeModule);
        abort_if($module === null, 404);

        $admin = Gate::allows('gef-demo-cms');
        if (($module['admin_only'] ?? false) && ! $admin) {
            abort(403);
        }

        $screenData = null;
        $record = null;
        $experience = null;
        if (UnifiedFrontendCatalogue::supports($activeModule)) {
            $view = $activeSection === null ? 'extension.module' : 'extension.section';
            $experience = UnifiedFrontendCatalogue::dashboard($activeModule);
            if ($activeSection !== null) {
                $screenData = UnifiedFrontendCatalogue::screen($activeModule, $activeSection);
                $record = UnifiedFrontendCatalogue::record($screenData, $request->query('record'));
            }
        } elseif (ExperienceCatalogue::supports($activeModule)) {
            if ($activeSection === null) {
                $view = 'experience.module';
            } else {
                $view = 'experience.section';
                $screenData = ExperienceCatalogue::screen($activeModule, $activeSection);
                $record = ExperienceCatalogue::record($screenData, $request->query('record'));
            }
            $experience = ExperienceCatalogue::dashboard($activeModule);
        }

        return response()->view('gef-integrated-platform::'.$view, [
            'user' => $request->user('web'),
            'modules' => ModuleRegistry::all(),
            'module' => $module,
            'activeModule' => $activeModule,
            'activeSection' => $activeSection,
            'section' => $activeSection !== null ? $module['sections'][$activeSection] : null,
            'isAdmin' => $admin,
            'sectionCount' => ModuleRegistry::sectionCount(),
            'experience' => $experience,
            'screenData' => $screenData,
            'record' => $record,
        ])->header('Cache-Control', 'private, no-store')
          ->header('X-Robots-Tag', 'noindex, nofollow')
          ->header('X-Content-Type-Options', 'nosniff');
    }
}
