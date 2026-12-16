<?php
namespace App\Modules\PublicPortal\Services\Cms;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsBanner;
use App\Modules\PublicPortal\Models\Cms\CmsBannerRevision;
use App\Modules\PublicPortal\Models\Cms\CmsActivityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class BannerDraftService
{
    public function create(User $actor, string $slug, array $content): CmsBanner
    {
        Gate::forUser($actor)->authorize('create', CmsBanner::class);
        $slug = Validator::make(['slug'=>$slug], ['slug'=>['required','string','max:160','regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/',Rule::unique('cms_banners','slug')]])->validate()['slug'];
        $data = $this->validate($content);
        return DB::transaction(function () use ($actor,$slug,$data) {
            $banner = new CmsBanner;
            $banner->forceFill(['slug'=>$slug,'created_by'=>$actor->getKey()])->save();
            $this->append($banner,$actor,$data,1,'banner.draft.created');
            return $banner->load('latestRevision');
        });
    }
    public function revise(User $actor, CmsBanner $banner, int $expected, array $content): CmsBannerRevision
    {
        Gate::forUser($actor)->authorize('update', $banner);
        $data = $this->validate($content);
        return DB::transaction(function () use ($actor,$banner,$expected,$data) {
            $locked = CmsBanner::query()->lockForUpdate()->findOrFail($banner->getKey());
            $current = (int) $locked->revisions()->max('revision_number');
            if ($current < 1 || $current !== $expected) throw ValidationException::withMessages(['revision'=>'This banner has changed. Reload before saving.']);
            return $this->append($locked,$actor,$data,$current+1,'banner.draft.revised');
        });
    }
    private function validate(array $content): array
    {
        $rules = [
            'title'=>['required','string','max:200'], 'summary'=>['nullable','string','max:1000'],
            'image_key'=>['required',Rule::in(array_keys(CmsBlockContent::IMAGES))], 'media_asset_id'=>['nullable','integer','exists:cms_media_assets,id'], 'image_alt'=>['required','string','max:200'],
            'cta_label'=>['nullable','required_with:cta_target','string','max:80'], 'cta_target'=>['nullable','required_with:cta_label',Rule::in(array_keys(CmsBlockContent::TARGETS))],
            'sort_order'=>['required','integer','between:0,9999'], 'enabled'=>['required','boolean'],
        ];
        $input = array_intersect_key($content,$rules);
        foreach (['title','summary','image_alt','cta_label','cta_target'] as $key) {
            if (is_string($input[$key] ?? null)) $input[$key] = trim($input[$key]) === '' ? null : trim($input[$key]);
        }
        return Validator::make($input,$rules)->validate();
    }
    private function append(CmsBanner $banner, User $actor, array $data, int $number, string $action): CmsBannerRevision
    {
        $revision = new CmsBannerRevision;
        $revision->forceFill(array_merge($data,['banner_id'=>$banner->getKey(),'revision_number'=>$number,'created_by'=>$actor->getKey(),'created_at'=>now()]))->save();
        $log = new CmsActivityLog;
        $log->forceFill(['actor_id'=>$actor->getKey(),'action'=>$action,'banner_revision_id'=>$revision->getKey(),'details'=>['revision_number'=>$number],'created_at'=>now()])->save();
        $banner->touch();
        return $revision;
    }
}
