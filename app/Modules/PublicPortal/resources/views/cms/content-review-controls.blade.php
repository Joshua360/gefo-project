<section class="review-panel" aria-label="Editorial review of saved {{ $reviewKind }} revision">
    <h2>Editorial handoff</h2>
    @if(session('cms_review_status'))<p role="status"><strong>{{ session('cms_review_status') }}</strong></p>@endif
    @if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <p><strong>{{ $reviewState['label'] }}</strong> for revision {{ $selected->revision_number }}.
        <span class="meta">{{ $reviewChecks['is_latest'] ? 'Latest saved revision' : 'Historical revision' }} &middot; {{ $reviewChecks['is_public'] ? 'Publicly designated' : 'Not public' }}</span>
    </p>
    @if($reviewState['event'])
        <p class="meta">Last decision by {{ $reviewState['event']->actor?->name ?? 'Unknown reviewer' }}
            &middot; {{ $reviewState['event']->created_at->format('d M Y H:i') }}
            @if($reviewState['event']->note) &middot; {{ $reviewState['event']->note }} @endif
        </p>
    @endif
    <div class="review-checks" aria-label="Content readiness checks">
        <p><strong>{{ $reviewChecks['label'] }}</strong></p>
        @if($reviewChecks['blockers'])
            <strong>Resolve before review:</strong>
            <ul>@foreach($reviewChecks['blockers'] as $problem)<li>{{ $problem }}</li>@endforeach</ul>
        @endif
        @if($reviewChecks['warnings'])
            <strong>Editorial reminders:</strong>
            <ul>@foreach($reviewChecks['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul>
        @endif
        @if(!$reviewChecks['blockers'] && !$reviewChecks['warnings'])<p>No automated blockers detected.</p>@endif
        <p class="meta">A human reviewer must also check factual accuracy, image rights and accessibility.</p>
    </div>
    @if($reviewChecks['is_latest'] && $reviewState['status'] === 'not_submitted')
        @if($reviewChecks['ready'])
            @can('gef-demo-cms')
                <form method="POST" action="{{ route('gef.cms.content.review', ['kind' => $reviewKind, 'record' => $reviewRecord->getKey()]) }}">
                    @csrf
                    <input type="hidden" name="action" value="submit">
                    <input type="hidden" name="revision_id" value="{{ $selected->getKey() }}">
                    <input type="hidden" name="expected_event_id" value="0">
                    <label for="content-review-submit-note">Optional editor note</label>
                    <textarea id="content-review-submit-note" name="note" maxlength="1500"></textarea>
                    <button type="submit">Submit revision for review</button>
                </form>
            @endcan
        @else
            <p>Fix the blocking checks before submitting this revision.</p>
        @endif
    @elseif($reviewChecks['is_latest'] && $reviewState['status'] === 'changes_requested')
        <p>Address the reviewer feedback, then save a new revision to resubmit.</p>
    @endif
    @if($reviewChecks['is_latest'] && $reviewState['status'] === 'submitted')
        @can('gef-cms-publish')
            <div class="review-actions">
                <form method="POST" action="{{ route('gef.cms.content.review', ['kind' => $reviewKind, 'record' => $reviewRecord->getKey()]) }}">
                    @csrf
                    <input type="hidden" name="action" value="approve">
                    <input type="hidden" name="revision_id" value="{{ $selected->getKey() }}">
                    <input type="hidden" name="expected_event_id" value="{{ $reviewState['event']->getKey() }}">
                    <label for="content-review-approval-note">Optional approval note</label>
                    <textarea id="content-review-approval-note" name="note" maxlength="1500"></textarea>
                    <button type="submit">Approve this revision</button>
                </form>
                <form method="POST" action="{{ route('gef.cms.content.review', ['kind' => $reviewKind, 'record' => $reviewRecord->getKey()]) }}">
                    @csrf
                    <input type="hidden" name="action" value="request_changes">
                    <input type="hidden" name="revision_id" value="{{ $selected->getKey() }}">
                    <input type="hidden" name="expected_event_id" value="{{ $reviewState['event']->getKey() }}">
                    <label for="content-review-changes-note">Required changes</label>
                    <textarea id="content-review-changes-note" name="note" maxlength="1500" required></textarea>
                    <button type="submit" class="secondary">Request changes</button>
                </form>
            </div>
        @else
            <p>A designated CMS publisher must review this submission.</p>
        @endcan
    @endif
    @if($selected->reviewEvents->isNotEmpty())
        <h3>Decision history for this revision</h3>
        <ol>
            @foreach($selected->reviewEvents->sortBy('id') as $event)
                <li><strong>{{ \App\Modules\PublicPortal\Services\Cms\CmsContentReviewWorkflow::LABELS[$event->action] ?? $event->action }}</strong>
                    &middot; {{ $event->actor?->name ?? 'Unknown reviewer' }}
                    &middot; {{ $event->created_at->format('d M Y H:i') }}
                    @if($event->note)<div>{{ $event->note }}</div>@endif
                </li>
            @endforeach
        </ol>
    @endif
    <p class="meta">{{ (!\App\Modules\PublicPortal\Services\Cms\CmsAccess::isDevelopment() || config('gef_cms.require_editorial_approval', false)) ? 'Publication requires approval of this exact revision.' : 'Approval decisions are recorded; local approval enforcement is currently off.' }}</p>
    <p class="meta">Every decision is append-only. Changes to approved content create a new revision requiring a separate review.</p>
</section>
