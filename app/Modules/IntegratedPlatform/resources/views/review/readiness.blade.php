@extends('gef-integrated-platform::layout')
@section('page_title', 'Frontend screen directory & acceptance')
@section('content')
<div class="s09-review">
    <section class="s09-page-hero s09-qa-hero">
        <div class="s09-review-hero-copy">
            <p class="s09-eyebrow">S10 · FRONTEND VERIFICATION</p>
            <h1>Every module.<br><em>Every screen.</em></h1>
            <p>A searchable inventory of the GEF presentation routes, with registration checks and an on-page browser review checklist.</p>
            <div class="s09-review-hero-actions"><a class="s09-cta s09-cta-light" href="#screen-inventory">Explore {{ count($screens) }} accessible screens <span aria-hidden="true">→</span></a><a class="s09-cta s09-cta-outline-light" href="{{ route('gef.platform.tour') }}">Guided tour</a></div>
        </div>
        <div class="s09-score-card"><span>ROUTE REGISTRATION</span><strong>{{ $registeredCount }}<small>/{{ count($screens) }}</small></strong><p>{{ $registeredCount === count($screens) ? 'All accessible preview destinations resolve to a registered Laravel route.' : 'Some routes are not registered; see the detail below.' }}</p><span class="s09-score-foot">Not an HTTP/browser test</span></div>
    </section>

    <div class="s09-review-stats">
        <div><span>Accessible screen routes</span><strong>{{ count($screens) }}</strong><small>{{ $isAdmin ? 'Including guarded F07 pages' : 'F07 excluded for member role' }}</small></div>
        <div><span>Registered destinations</span><strong>{{ $registeredCount }}</strong><small>Route matching only</small></div>
        <div><span>Frontend assets</span><strong>{{ count(array_filter($assetChecks, fn ($item) => $item['exists'])) }}/{{ count($assetChecks) }}</strong><small>Present on local disk</small></div>
        <div><span>Checks needing attention</span><strong>{{ count($issues) }}</strong><small>Automated inventory findings</small></div>
    </div>

    @if($issues !== [])
        <section class="s09-issue" role="alert"><h2>Registration or asset issues found</h2><ul>@foreach($issues as $issue)<li>{{ $issue }}</li>@endforeach</ul></section>
    @else
        <div class="s09-good-note" role="status"><span aria-hidden="true">✓</span><div><strong>Local inventory checks passed.</strong><p>Named routes resolve and presentation assets exist. Browser rendering, permissions, responsive behavior and accessibility still require testing.</p></div></div>
    @endif

    <section id="screen-inventory" class="s09-inventory" aria-labelledby="s09-inventory-heading">
        <div class="s09-section-header"><div><p class="s09-eyebrow">SYSTEM-WIDE SCREEN DIRECTORY</p><h2 id="s09-inventory-heading">Open any registered screen</h2><p>Use search and module filters to locate a page. The list reflects your current access level.</p></div><span class="s09-small-counter" data-s09-inventory-count aria-live="polite">{{ count($screens) }} of {{ count($screens) }} screens</span></div>
        <div class="s09-directory-controls">
            <div><label for="s09-directory-search">Search screens</label><input data-s09-inventory-search id="s09-directory-search" type="search" placeholder="Search projects, approvals, evidence, analytics…" autocomplete="off"></div>
            <div><label for="s09-directory-module">Module</label><select data-s09-inventory-module id="s09-directory-module"><option value="all">All accessible modules</option>@foreach($modules as $key => $item)@if(!($item['admin_only'] ?? false) || $isAdmin)<option value="{{ $key }}">{{ strtoupper($key) }} — {{ $item['title'] }}</option>@endif @endforeach</select></div>
            <button type="button" class="s09-reset-button" data-s09-inventory-clear>Clear filters</button>
        </div>
        <div class="s09-directory-grid" data-s09-directory>
            @foreach($screens as $screen)
                <a href="{{ $screen['path'] }}" class="s09-directory-item" data-s09-inventory-item data-module="{{ strtolower($screen['code']) }}">
                    <span class="s09-directory-code">{{ $screen['code'] }}</span>
                    <span class="s09-directory-copy"><strong>{{ $screen['label'] }}</strong><small>{{ $screen['module'] }}</small><span>{{ $screen['description'] }}</span></span>
                    <span class="s09-directory-tail"><span class="{{ $screen['registered'] ? 's09-status-good' : 's09-status-bad' }}">{{ $screen['registered'] ? 'Route found' : 'Missing' }}</span><span aria-hidden="true">↗</span></span>
                </a>
            @endforeach
        </div>
        <p class="s09-empty" data-s09-inventory-empty hidden>No screens match. Clear the filters to see the full directory.</p>
    </section>

    <section class="s09-acceptance" aria-labelledby="s09-acceptance-heading">
        <div class="s09-section-header"><div><p class="s09-eyebrow">MANUAL ACCEPTANCE</p><h2 id="s09-acceptance-heading">Browser verification checklist</h2><p>Check each item only after verifying it on your computer. Checkmarks are not saved or submitted.</p></div><div class="s09-qa-progress" data-s09-check-progress>0 / 8 reviewed</div></div>
        <div class="s09-qa-list" data-s09-checklist>
            @foreach([
                ['Desktop layout', 'Open F00–F07 on a desktop-width browser and confirm that panels, tables and navigation remain readable.'],
                ['Tablet and mobile', 'Check navigation and content at approximately 768px and 375px width.'],
                ['Keyboard access', 'Use Tab, Enter, Escape and Ctrl+K to navigate; focus must remain visible.'],
                ['All module links', 'Open each module dashboard and at least one nested screen from its sidebar.'],
                ['Data interactions', 'Try demo search, filters, record details, approval cards and scripted AI preview.'],
                ['Role boundaries', 'Confirm a regular member cannot open F07 or see protected F06 CMS links.'],
                ['Existing routes', 'Confirm /portal, /admin, /members and established CMS destinations still work.'],
                ['No unsafe writes', 'Confirm preview forms cannot persist data, approve requests or create real users.'],
            ] as $check)
                <label class="s09-check-item"><input type="checkbox" data-s09-check><span class="s09-check-box" aria-hidden="true"></span><span><strong>{{ $check[0] }}</strong><small>{{ $check[1] }}</small></span></label>
            @endforeach
        </div>
        <p class="s09-check-disclaimer">Local visual checklist only. For automated HTTP and authorization checks, run <code>php artisan test --filter=PlatformPresentationAcceptanceTest</code> using your configured test environment.</p>
    </section>

    <div class="s09-tour-footer"><div><p class="s09-eyebrow">NEXT DELIVERY BOUNDARY</p><h2>Frontend coverage is not backend completion.</h2><p>Production authentication, shared data contracts, real approvals, document access, analytics and live content integration require separate backend acceptance.</p></div><a class="s09-cta s09-cta-dark" href="{{ route('gef.platform.home') }}">Return to F00 <span aria-hidden="true">→</span></a></div>
</div>
@endsection
