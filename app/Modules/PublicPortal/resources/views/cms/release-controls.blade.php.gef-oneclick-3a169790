<section class="notice" aria-label="CMS publication">
    <h2>Publication</h2>
    @if(\App\Modules\PublicPortal\Services\Cms\CmsAccess::isDevelopment())
        <p>Local demonstration publication (not formal GEF approval).</p>
    @else
        <p>Publishing updates the publicly visible GEF portal. Confirm the revision and its content carefully.</p>
    @endif
    @if(session('cms_release_status'))<p role="status"><strong>{{ session('cms_release_status') }}</strong></p>@endif
    @if($errors->any())<div role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
    @can('gef-cms-publish')
        @if($releaseKind === 'page')
            <p class="meta">For ordinary page updates, open Edit page and click Save to publish directly. These controls are for separate manual publication and withdrawal.</p>
        @endif
        @php($isPublished = (int)$releaseRecord->published_revision_id === (int)$selected->getKey())
        @php($isLatest = (int)$releaseRecord->revisions()->max('revision_number') === (int)$selected->revision_number)
        @if($isPublished || $isLatest)
            @php($needsApproval = !\App\Modules\PublicPortal\Services\Cms\CmsAccess::isDevelopment()
                || config('gef_cms.require_editorial_approval', false)
                || ($releaseKind === 'page' && config('gef_cms.require_page_review_approval', false)))
            @if(!$isPublished && $needsApproval && (($reviewState['status'] ?? 'not_submitted') !== 'approved'))
                <p>Separate manual publication requires an editorial approval. If you are the CMS publisher, you can instead open Edit page and click Save to publish the current content directly.</p>
            @else
            <form method="POST" action="{{ route('gef.cms.release',['kind'=>$releaseKind,'record'=>$releaseRecord->getKey()]) }}">
                @csrf
                <input type="hidden" name="revision_id" value="{{ $selected->getKey() }}">
                <input type="hidden" name="expected_pointer" value="{{ $releaseRecord->published_revision_id ?? 0 }}">
                <input type="hidden" name="operation" value="{{ $isPublished ? 'withdraw' : 'publish' }}">
                <label><input type="checkbox" name="confirmed" value="1" required> I approve this {{ $isPublished ? 'withdrawal' : 'publication of the selected saved revision' }}.</label>
                <button style="display:block;margin-top:12px;background:#005833;color:white;border:0;border-radius:6px;padding:10px 16px;cursor:pointer;font:inherit" type="submit">{{ $isPublished ? 'Withdraw publication' : 'Publish latest revision' }}</button>
            </form>
            @endif
        @else
            <p>Historical revision. Save a new revision before publishing. Only the current publication can be withdrawn.</p>
        @endif
    @else
        <p>You may review and edit draft content, but only a designated CMS publisher can publish or withdraw it.</p>
    @endcan
</section>
