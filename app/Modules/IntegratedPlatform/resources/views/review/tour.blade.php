@extends('gef-integrated-platform::layout')
@section('page_title', 'Guided presentation tour')
@section('content')
<div class="s09-review">
    <section class="s09-page-hero s09-tour-hero">
        <div class="s09-review-hero-copy">
            <p class="s09-eyebrow">S09 · SYSTEM-WIDE DEMONSTRATION</p>
            <h1>One platform.<br><em>{{ count($journeys) }} connected stories.</em></h1>
            <p>Present the entire GEF system through realistic cross-module journeys. Each step opens a navigable frontend—not a live approval, document or financial transaction.</p>
            <div class="s09-review-hero-actions"><a class="s09-cta s09-cta-light" href="#s09-journeys">Browse walkthroughs <span aria-hidden="true">→</span></a><a class="s09-cta s09-cta-outline-light" href="{{ route('gef.platform.readiness') }}">Screen directory & QA</a></div>
        </div>
        <div class="s09-journey-art" aria-hidden="true"><div class="s09-journey-orbit"><span>F01</span><span>F02</span><span>F03</span><span>F04</span><span>F05</span><span>F06</span><strong>GEF</strong></div></div>
    </section>

    <div class="s09-review-stats" aria-label="Presentation scope">
        <div><span>Integrated workspace</span><strong>01</strong><small>Existing Laravel application</small></div>
        <div><span>Functional modules</span><strong>07</strong><small>F01 through F07</small></div>
        <div><span>Registered screens</span><strong>{{ $sectionCount }}</strong><small>Across F00–F07</small></div>
        <div><span>Walkthroughs available</span><strong>{{ count($journeys) }}</strong><small>Role-aware presentation journeys</small></div>
    </div>

    <section id="s09-journeys" class="s09-tour-main" aria-labelledby="s09-journeys-title">
        <div class="s09-section-header"><div><p class="s09-eyebrow">GUIDED PRESENTATION</p><h2 id="s09-journeys-title">Choose a connected journey</h2><p>Use the open-screen links in order. Each destination is an existing page with sample records and clearly stated backend limitations.</p></div><a href="{{ route('gef.platform.home') }}" class="s09-text-link">Platform dashboard ↗</a></div>
        <div class="s09-journey-list">
            @foreach($journeys as $journey)
                <article class="s09-journey" style="--s09-journey-accent:{{ $journey['accent'] }}">
                    <div class="s09-journey-heading"><div class="s09-journey-number">{{ $journey['code'] }}</div><div><span class="s09-kicker">{{ $journey['audience'] }}</span><h3>{{ $journey['label'] }}</h3><p>{{ $journey['summary'] }}</p></div></div>
                    <ol class="s09-journey-path">
                        @foreach($journey['steps'] as $step)
                            <li><a href="{{ route('gef.platform.section', ['module'=>$step[0],'section'=>$step[1]]) }}" aria-label="Step {{ $loop->iteration }}: {{ $step[2] }}">
                                <span class="s09-path-step">{{ sprintf('%02d',$loop->iteration) }}</span>
                                <span class="s09-path-text"><span class="s09-path-module">{{ strtoupper($step[0]) }} · {{ $step[2] }}</span><small>{{ $step[3] }}</small></span>
                                <span class="s09-path-arrow" aria-hidden="true">↗</span>
                            </a></li>
                        @endforeach
                    </ol>
                </article>
            @endforeach
        </div>
    </section>
    <section class="s09-tour-footer">
        <div><p class="s09-eyebrow">PRESENTATION GUIDANCE</p><h2>What this milestone proves</h2><p>Screen coverage, working links, layout consistency and a credible demonstration path. It does <strong>not</strong> prove that the module backends, production roles, AI or approvals are operational.</p></div>
        <a class="s09-cta s09-cta-dark" href="{{ route('gef.platform.readiness') }}">Review frontend acceptance <span aria-hidden="true">→</span></a>
    </section>
</div>
@endsection
