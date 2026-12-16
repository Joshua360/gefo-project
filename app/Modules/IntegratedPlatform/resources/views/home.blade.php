@extends('gef-integrated-platform::layout')

@section('page_title', 'Platform overview')

@section('content')
<section class="platform-hero">
    <div class="platform-hero-copy">
        <p class="platform-eyebrow">GEF / INTEGRATED PLATFORM</p>
        <h1>One platform.<br>Connected capabilities.</h1>
        <p>The shared entry point for GEF project management, performance, records, workflows, intelligence, public communication and identity.</p>
        <div class="platform-hero-actions"><a href="{{ route('gef.platform.module', ['module'=>'f01']) }}" class="platform-button platform-button-light">Explore modules <span aria-hidden="true">→</span></a><a href="{{ route('gef.platform.module', ['module'=>'f02']) }}" class="platform-button platform-button-ghost">Monitoring &amp; results</a></div>
    </div>
    <div class="platform-hero-art" aria-hidden="true"><div class="platform-hero-ring ring-one"></div><div class="platform-hero-ring ring-two"></div><div class="platform-hero-ring ring-three"></div><div class="platform-hero-mark">GEF</div></div>
</section>



<div class="platform-facts" aria-label="Frontend coverage">
    <div class="platform-fact"><span>Integrated application</span><strong>01</strong><small>One Laravel codebase</small></div>
    <div class="platform-fact"><span>Functional modules</span><strong>07</strong><small>Across all functional areas</small></div>
    <div class="platform-fact"><span>Platform areas</span><strong>{{ count($modules) }}</strong><small>Including platform overview</small></div>
    <div class="platform-fact"><span>Mapped screens</span><strong>{{ $sectionCount }}</strong><small>Read-only frontend routes</small></div>
</div>

<div class="platform-section-heading"><div><p class="platform-eyebrow">WORKSPACE DIRECTORY</p><h2>Explore the integrated modules</h2><p>Every available module opens a real dashboard. Select any screen to inspect its planned layout and scope.</p></div><span class="platform-small-note">FRONTEND STRUCTURE · NOT LIVE OPERATIONS</span></div>
<div class="platform-module-grid">
    @foreach($modules as $key => $item)
        @if($key !== 'f00' && (!($item['admin_only'] ?? false) || $isAdmin))
            <a class="platform-module-card" href="{{ route('gef.platform.module', ['module' => $key]) }}" style="--module-accent: {{ $item['color'] }}">
                <div class="platform-module-card-top"><span class="platform-module-card-code">{{ $item['discipline'] }}</span><span class="platform-module-arrow" aria-hidden="true">↗</span></div>
                <h3>{{ $item['title'] }}</h3><p>{{ $item['description'] }}</p>
                <div class="platform-module-card-foot"><span>{{ count($item['sections']) }} mapped screens</span><span>Explore module</span></div>
            </a>
        @endif
    @endforeach
</div>

<div class="platform-two-column">
    <section class="platform-panel">
        <div class="platform-panel-title"><div><p class="platform-eyebrow">CONNECTED WORKSPACES</p><h2>Navigate across the programme</h2></div><span class="platform-panel-symbol" aria-hidden="true">◎</span></div>
        <a class="platform-feature-line" href="{{ route('gef.platform.module', ['module'=>'f01']) }}"><span><strong>Projects and funding</strong><small>Programme records, implementing partners and financial commitments.</small></span><span aria-hidden="true">→</span></a>
        <a class="platform-feature-line" href="{{ route('gef.platform.module', ['module'=>'f02']) }}"><span><strong>Results and performance</strong><small>Indicators, milestones, monitoring and evaluations.</small></span><span aria-hidden="true">→</span></a>
        <a class="platform-feature-line" href="{{ route('gef.platform.module', ['module'=>'f03']) }}"><span><strong>Documents and evidence</strong><small>Controlled records, document versions and supporting evidence.</small></span><span aria-hidden="true">→</span></a>
    </section>
    <section class="platform-panel platform-panel-soft"><p class="platform-eyebrow">WORKING TOGETHER</p><h2>One connected platform</h2>
        <ol class="platform-steps"><li><span>01</span><div><strong>Review programmes</strong><p>Explore project portfolios and programme cycles in one place.</p></div></li><li><span>02</span><div><strong>Monitor delivery</strong><p>Follow progress, evidence and approvals across workspaces.</p></div></li><li><span>03</span><div><strong>Share insights</strong><p>Open analytics and the public information portal from the same application.</p></div></li></ol>
    </section>
</div>
@endsection
