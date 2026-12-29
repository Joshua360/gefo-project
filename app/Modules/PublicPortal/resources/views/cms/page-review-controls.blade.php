<section class="review-panel" aria-label="Page editorial handoff">
    <h2>Editorial handoff</h2>
    @if(session('cms_review_status'))<p role="status"><strong>{{ session('cms_review_status') }}</strong></p>@endif
    <p><strong>{{ $reviewState['label'] }}</strong> for revision {{ $selected->revision_number }}.</p>
    @if($reviewState['event'])
        <p class="meta">Last decision: {{ $reviewState['event']->actor?->name ?? 'Unknown reviewer' }}
            &middot; {{ $reviewState['event']->created_at->format('d M Y H:i') }}
            @if($reviewState['event']->note) &middot; {{ $reviewState['event']->note }} @endif
        </p>
    @endif
    @php($canSubmit = $review['is_latest'] && $review['ready'] && $reviewState['status'] === 'not_submitted')
    @if($review['is_latest'] && $reviewState['status'] === 'changes_requested')
        <p>Save a new draft revision after addressing the feedback, then submit that revision.</p>
    @elseif($canSubmit)
        @can('gef-demo-cms')
            <form method="POST" action="{{ route('gef.cms.pages.review', ['page' => $page->getKey()]) }}">
                @csrf
                <input type="hidden" name="action" value="submit">
                <input type="hidden" name="revision_id" value="{{ $selected->getKey() }}">
                <input type="hidden" name="expected_event_id" value="0">
                <label for="review-submit-note">Optional review note</label>
                <textarea id="review-submit-note" name="note" maxlength="1500" placeholder="Context or questions for the reviewer"></textarea>
                <button type="submit">Submit revision for review</button>
            </form>
        @endcan
    @elseif($review['is_latest'] && !$review['ready'])
        <p>Resolve all blocking automated checks before submitting this draft for review.</p>
    @endif

    @if($review['is_latest'] && $reviewState['status'] === 'submitted')
        @can('gef-cms-publish')
            <div class="actions">
                <form method="POST" action="{{ route('gef.cms.pages.review', ['page' => $page->getKey()]) }}">
                    @csrf
                    <input type="hidden" name="action" value="approve">
                    <input type="hidden" name="revision_id" value="{{ $selected->getKey() }}">
                    <input type="hidden" name="expected_event_id" value="{{ $reviewState['event']->getKey() }}">
                    <label for="review-approve-note">Approval note (optional)</label>
                    <textarea id="review-approve-note" name="note" maxlength="1500" placeholder="Checks or editorial sign-off"></textarea>
                    <button type="submit">Approve this revision</button>
                </form>
                <form method="POST" action="{{ route('gef.cms.pages.review', ['page' => $page->getKey()]) }}">
                    @csrf
                    <input type="hidden" name="action" value="request_changes">
                    <input type="hidden" name="revision_id" value="{{ $selected->getKey() }}">
                    <input type="hidden" name="expected_event_id" value="{{ $reviewState['event']->getKey() }}">
                    <label for="review-changes-note">Changes required (mandatory)</label>
                    <textarea id="review-changes-note" name="note" maxlength="1500" required placeholder="Explain what needs to change"></textarea>
                    <button type="submit" class="muted">Request changes</button>
                </form>
            </div>
        @else
            <p>A CMS publisher must make the approval decision.</p>
        @endcan
    @endif
    @if($selected->reviewEvents->isNotEmpty())
        <h3>Decision history for this revision</h3>
        <ol>
            @foreach($selected->reviewEvents->sortBy('id') as $decision)
                <li>
                    <strong>{{ \App\Modules\PublicPortal\Services\Cms\CmsPageReviewWorkflow::LABELS[$decision->action] ?? $decision->action }}</strong>
                    &middot; {{ $decision->actor?->name ?? 'Unknown reviewer' }}
                    &middot; {{ $decision->created_at->format('d M Y H:i') }}
                    @if($decision->note)<div>{{ $decision->note }}</div>@endif
                </li>
            @endforeach
        </ol>
    @endif
    @if(!\App\Modules\PublicPortal\Services\Cms\CmsAccess::isDevelopment() || config('gef_cms.require_page_review_approval', false) || config('gef_cms.require_editorial_approval', false))
        <p class="meta">Manual publication through Review &amp; history requires an approved review. Authorized CMS publishers can also edit a page and click Save to publish directly; that decision is separately recorded in the audit history.</p>
    @else
        <p class="meta">Review decisions are recorded, but the local approval requirement is not yet enabled.</p>
    @endif
    <p class="meta">Every decision is preserved in append-only history. Editing creates a new revision that must be reviewed separately.</p>
</section>
