<?php
namespace App\Modules\PublicPortal\Services\Cms;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\{CmsPage,CmsArticle,CmsBanner,CmsMenu,CmsSetting,CmsActivityLog};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Temporary local release boundary. F04 must replace this before production. */
final class LocalPublicationService
{
    public const TYPES = ['page'=>CmsPage::class,'article'=>CmsArticle::class,'banner'=>CmsBanner::class,'menu'=>CmsMenu::class,'setting'=>CmsSetting::class];
    public const HISTORY = ['page'=>'gef.cms.pages.history','article'=>'gef.cms.articles.history','banner'=>'gef.cms.banners.history','menu'=>'gef.cms.menus.history','setting'=>'gef.cms.settings.history'];

    public function release(User $actor, string $kind, int $id, int $revision, int $expectedPointer, bool $withdraw = false): void
    {
        if (!app()->environment(['local','testing']) || !$actor->exists || !isset(self::TYPES[$kind])) {
            throw new AuthorizationException('Local CMS release only.');
        }
        $current = User::query()->find($actor->getKey());
        if (!$current) throw new AuthorizationException('Account not found.');
        Gate::forUser($current)->authorize('gef-demo-cms');
        $class = self::TYPES[$kind];
        DB::transaction(function () use ($current,$kind,$class,$id,$revision,$expectedPointer,$withdraw): void {
            $record = $class::query()->lockForUpdate()->findOrFail($id);
            Gate::forUser($current)->authorize('update', $record);
            $pointer = (int) ($record->published_revision_id ?? 0);
            if ($pointer !== $expectedPointer) {
                throw ValidationException::withMessages(['release'=>'Publication changed. Reload the history before continuing.']);
            }
            $selected = $record->revisions()->whereKey($revision)->firstOrFail();
            if ($withdraw) {
                if ($pointer !== $revision) throw ValidationException::withMessages(['release'=>'Select the currently published revision to withdraw it.']);
                $next = null;
            } else {
                $latest = $record->revisions()->orderByDesc('revision_number')->firstOrFail();
                if ((int)$latest->getKey() !== $revision) throw ValidationException::withMessages(['release'=>'Only the latest saved revision can be published. Reload before continuing.']);
                if ($kind === 'article' && in_array($record->slug, ['portfolio-briefing-preview','field-stories-preview','knowledge-sharing-preview'], true)) {
                    throw ValidationException::withMessages(['release'=>'This slug is reserved for the original illustrative article. Create an article with a different slug.']);
                }
                if ($pointer === $revision && $record->published_at?->lte(now())) return;
                $next = $revision;
            }
            $record->forceFill(['published_revision_id'=>$next,'published_at'=>$next === null ? null : now()])->save();
            $log = new CmsActivityLog;
            $log->forceFill(['actor_id'=>$current->getKey(),'action'=>$kind.($withdraw ? '.demo.withdrawn' : '.demo.published'),$kind.'_revision_id'=>$selected->getKey(),'details'=>['revision_number'=>$selected->revision_number,'previous_published_revision_id'=>$pointer ?: null,'new_published_revision_id'=>$next,'mode'=>'local_demo'],'created_at'=>now()])->save();
        });
    }
}
