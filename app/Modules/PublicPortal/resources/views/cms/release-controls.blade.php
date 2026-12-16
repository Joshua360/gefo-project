<section class="notice" aria-label="Local demonstration publication">
    <h2>Local demonstration publication</h2>
    <p>This releases content only to the local development portal. It is not formal F04 approval.</p>
    @if(session('cms_release_status'))<p role="status"><strong>{{ session('cms_release_status') }}</strong></p>@endif
    @if($errors->any())<div role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
    @php($isPublished = (int)$releaseRecord->published_revision_id === (int)$selected->getKey())
    @php($isLatest = (int)$releaseRecord->revisions()->max('revision_number') === (int)$selected->revision_number)
    @if($isPublished || $isLatest)
        <form method="POST" action="{{ route('gef.cms.release',['kind'=>$releaseKind,'record'=>$releaseRecord->getKey()]) }}">
            @csrf
            <input type="hidden" name="revision_id" value="{{ $selected->getKey() }}">
            <input type="hidden" name="expected_pointer" value="{{ $releaseRecord->published_revision_id ?? 0 }}">
            <input type="hidden" name="operation" value="{{ $isPublished ? 'withdraw' : 'publish' }}">
            <label><input type="checkbox" name="confirmed" value="1" required> I confirm this {{ $isPublished ? 'withdrawal' : 'release of the selected saved revision' }} to the development portal.</label>
            <button style="display:block;margin-top:12px;background:#005833;color:white;border:0;border-radius:6px;padding:10px 16px;cursor:pointer;font:inherit" type="submit">{{ $isPublished ? 'Withdraw publication' : 'Publish latest revision' }}</button>
        </form>
    @else
        <p>Historical revision. Edit and save a new revision before publishing. Only the current publication can be withdrawn.</p>
    @endif
</section>
