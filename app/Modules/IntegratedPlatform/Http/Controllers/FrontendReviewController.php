<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Http\Controllers;

use App\Modules\IntegratedPlatform\Support\ModuleRegistry;
use App\Modules\IntegratedPlatform\Support\PresentationJourneys;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/** Local/test-only presentation directory. It performs no write or database operations. */
final class FrontendReviewController
{
    public function internal(Request $request): Response
    {
        // Unlisted URL is a navigation choice, not a security boundary; the gate is.
        abort_unless(Gate::allows('gef-demo-cms'), 403);

        return $this->render('owner', $request, true, []);
    }

    public function tour(Request $request): Response
    {
        abort_unless(Gate::allows('gef-demo-cms'), 403);
        $isAdmin = true;

        return $this->render('tour', $request, $isAdmin, [
            'journeys' => PresentationJourneys::all($isAdmin),
        ]);
    }

    public function readiness(Request $request): Response
    {
        abort_unless(Gate::allows('gef-demo-cms'), 403);
        $isAdmin = true;
        $screens = [];
        $issues = [];

        foreach (ModuleRegistry::all() as $code => $module) {
            if (($module['admin_only'] ?? false) && ! $isAdmin) {
                continue;
            }
            foreach ($module['sections'] as $slug => $definition) {
                $path = route('gef.platform.section', [
                    'module' => $code,
                    'section' => $slug,
                ], false);
                $registered = false;
                try {
                    $matched = Route::getRoutes()->match(Request::create($path, 'GET'));
                    $registered = $matched->getName() === 'gef.platform.section';
                } catch (\Throwable) {
                    // A missing registration is a fail, not a reason to crash the index.
                }
                if (! $registered) {
                    $issues[] = 'Unregistered route: '.$path;
                }
                $screens[] = [
                    'code' => strtoupper($code),
                    'module' => $module['title'],
                    'label' => $definition['label'],
                    'description' => $definition['description'],
                    'path' => $path,
                    'registered' => $registered,
                ];
            }
        }

        $assets = [
            'platform.css', 'platform.js',
            'experience.css', 'experience.js',
            's05-s06.css', 's05-s06.js',
            's07-s08.css', 's07-s08.js',
            's09-s10.css', 's09-s10.js',
        ];
        $assetChecks = [];
        foreach ($assets as $asset) {
            $exists = is_file(public_path('gef-integrated-platform/'.$asset));
            $assetChecks[] = ['name' => $asset, 'exists' => $exists];
            if (! $exists) {
                $issues[] = 'Missing presentation asset: '.$asset;
            }
        }

        foreach (['gef.platform.tour', 'gef.platform.readiness', 'gef.portal.home', 'gef.members.dashboard'] as $name) {
            if (! Route::has($name)) {
                $issues[] = 'Missing named route: '.$name;
            }
        }

        return $this->render('readiness', $request, $isAdmin, [
            'screens' => $screens,
            'registeredCount' => count(array_filter($screens, static fn (array $row): bool => $row['registered'])),
            'assetChecks' => $assetChecks,
            'issues' => $issues,
        ]);
    }

    private function render(string $view, Request $request, bool $isAdmin, array $data): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        return response()->view('gef-integrated-platform::review.'.$view, array_merge([
            'user' => $request->user('web'),
            'modules' => ModuleRegistry::all(),
            'module' => ModuleRegistry::find('f00'),
            'activeModule' => 'f00',
            'activeSection' => null,
            'section' => null,
            'isAdmin' => $isAdmin,
            'sectionCount' => ModuleRegistry::sectionCount(),
        ], $data))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
