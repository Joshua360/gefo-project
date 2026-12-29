<?php
namespace App\Modules\PublicPortal\Http\Controllers;
use App\Modules\PublicPortal\Models\Cms\CmsMenu;
use App\Modules\PublicPortal\Models\Cms\CmsSetting;
use App\Modules\PublicPortal\Services\Cms\CmsContentReviewWorkflow;
use App\Modules\PublicPortal\Services\Cms\CmsContentEditorialChecks;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
final class CmsConfigurationHistoryController
{
    public function menu(CmsMenu $menu,?string $revision=null): Response { return $this->preview($menu,$revision); }
    public function settings(CmsSetting $setting,?string $revision=null): Response { return $this->preview($setting,$revision); }
    private function preview(CmsMenu|CmsSetting $record,?string $revision): Response
    {
        abort_unless(\App\Modules\PublicPortal\Services\Cms\CmsAccess::enabled(),404);
        Gate::authorize('view',$record);
        $selected=$record->revisions()->with(['creator', 'latestReviewEvent.actor', 'reviewEvents.actor'])->when($revision!==null,fn ($query)=>$query->where('revision_number',$revision))->orderByDesc('revision_number')->firstOrFail();
        $revisions=$record->revisions()->with('creator')->orderByDesc('revision_number')->paginate(20);
        $kind=$record instanceof CmsMenu?'menu':'setting';
        $slug=$kind==='menu'?'menus':'settings';
        $reviewKind = $kind;
        $reviewRecord = $record;
        $reviewState = app(CmsContentReviewWorkflow::class)->state($selected);
        $reviewChecks = app(CmsContentEditorialChecks::class)->inspect($kind, $record, $selected);
        return response()->view('gef-cms::configuration-history',compact('record','selected','revisions','kind','slug','reviewKind','reviewRecord','reviewState','reviewChecks'))
            ->header('Cache-Control','private, no-store, max-age=0')->header('X-Robots-Tag','noindex, nofollow')->header('X-Content-Type-Options','nosniff');
    }
}
