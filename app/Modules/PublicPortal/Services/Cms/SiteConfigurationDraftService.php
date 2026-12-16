<?php
namespace App\Modules\PublicPortal\Services\Cms;
use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsMenu;
use App\Modules\PublicPortal\Models\Cms\CmsMenuRevision;
use App\Modules\PublicPortal\Models\Cms\CmsSetting;
use App\Modules\PublicPortal\Models\Cms\CmsSettingRevision;
use App\Modules\PublicPortal\Models\Cms\CmsActivityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SiteConfigurationDraftService
{
    public function createMenu(User $actor, string $location, array $data): CmsMenu
    {
        Gate::forUser($actor)->authorize('create',CmsMenu::class);
        $location = Validator::make(['location'=>$location],['location'=>['required',Rule::in(array_keys(CmsSiteConfiguration::LOCATIONS)),Rule::unique('cms_menus','location')]])->validate()['location'];
        $content=CmsSiteConfiguration::menu($data);
        return DB::transaction(function () use ($actor,$location,$content) {
            $record=new CmsMenu;
            $record->forceFill(['location'=>$location,'created_by'=>$actor->getKey()])->save();
            $this->append($actor,$record,1,$content);
            return $record->load('latestRevision');
        });
    }
    public function createSettings(User $actor,array $data): CmsSetting
    {
        Gate::forUser($actor)->authorize('create',CmsSetting::class);
        if (CmsSetting::query()->where('key','site')->exists()) throw ValidationException::withMessages(['site_name'=>'Site settings already exist. Edit the existing record.']);
        $content=CmsSiteConfiguration::settings($data);
        return DB::transaction(function () use ($actor,$content) {
            $record=new CmsSetting;
            $record->forceFill(['key'=>'site','created_by'=>$actor->getKey()])->save();
            $this->append($actor,$record,1,$content);
            return $record->load('latestRevision');
        });
    }
    public function revise(User $actor, CmsMenu|CmsSetting $record, int $expected, array $data): CmsMenuRevision|CmsSettingRevision
    {
        Gate::forUser($actor)->authorize('update',$record);
        $content=$record instanceof CmsMenu ? CmsSiteConfiguration::menu($data) : CmsSiteConfiguration::settings($data);
        return DB::transaction(function () use ($actor,$record,$expected,$content) {
            $locked=$record->newQuery()->lockForUpdate()->findOrFail($record->getKey());
            $current=(int)$locked->revisions()->max('revision_number');
            if ($current<1 || $current!==$expected) throw ValidationException::withMessages(['revision'=>'This configuration has changed. Reload before saving.']);
            return $this->append($actor,$locked,$current+1,$content);
        });
    }
    private function append(User $actor, CmsMenu|CmsSetting $record, int $number, array $content): CmsMenuRevision|CmsSettingRevision
    {
        $kind=$record instanceof CmsMenu ? 'menu' : 'setting';
        $revision=$kind==='menu' ? new CmsMenuRevision : new CmsSettingRevision;
        $revision->forceFill([$kind.'_id'=>$record->getKey(),'revision_number'=>$number,'content'=>$content,'created_by'=>$actor->getKey(),'created_at'=>now()])->save();
        $log=new CmsActivityLog;
        $log->forceFill(['actor_id'=>$actor->getKey(),'action'=>$kind.($number===1?'.draft.created':'.draft.revised'),$kind.'_revision_id'=>$revision->getKey(),'details'=>['revision_number'=>$number],'created_at'=>now()])->save();
        $record->touch();
        return $revision;
    }
}
