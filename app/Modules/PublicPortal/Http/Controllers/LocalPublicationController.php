<?php
namespace App\Modules\PublicPortal\Http\Controllers;

use App\Models\User;
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class LocalPublicationController
{
    public function __invoke(Request $request, string $kind, string $record, LocalPublicationService $service): RedirectResponse
    {
        abort_unless(\App\Modules\PublicPortal\Services\Cms\CmsAccess::enabled() && isset(LocalPublicationService::TYPES[$kind]),404);
        $actor = $request->user('web');
        abort_unless($actor instanceof User,403);
        $data = $request->validate([
            'revision_id'=>['required','integer','min:1'],
            'expected_pointer'=>['required','integer','min:0'],
            'operation'=>['required','in:publish,withdraw'],
            'confirmed'=>['accepted'],
        ]);
        $service->release($actor,$kind,(int)$record,(int)$data['revision_id'],(int)$data['expected_pointer'],$data['operation']==='withdraw');
        return redirect()->route(LocalPublicationService::HISTORY[$kind],[$kind=>$record])->with('cms_release_status',$data['operation']==='withdraw' ? 'Publication withdrawn. History is preserved.' : 'Latest saved revision published to the portal.');
    }
}
