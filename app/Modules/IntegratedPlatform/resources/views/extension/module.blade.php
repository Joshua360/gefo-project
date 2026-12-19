@extends('gef-integrated-platform::layout')

@section('page_title', $module['short'].' | '.$module['title'])

@section('page_assets')
<link rel="stylesheet" href="{{ asset('gef-integrated-platform/s07-s08.css') }}?v=s08-1">
@endsection

@section('content')
<div class="s78" style="--s78-accent: {{ $module['color'] }}">
    <div class="s78-prehead"><span>{{ $experience['overline'] }}</span><span class="s78-tag">INTEGRATED FRONTEND · LOCAL PREVIEW</span></div>
    <section class="s78-hero" aria-labelledby="s78-module-heading">
        <div class="s78-hero-content">
            <span class="s78-overline">{{ $module['short'] }} · {{ $module['discipline'] }}</span>
            <h1 id="s78-module-heading">{{ $experience['headline'] }}</h1>
            <p>{{ $experience['lead'] }}</p>
            <div class="s78-hero-actions">
                @if($activeModule === 'f06')
                    <a class="s78-btn s78-btn-light" href="{{ route('gef.portal.home') }}">Explore public portal <span aria-hidden="true">↗</span></a>
                    @if($isAdmin)
                        <a class="s78-btn s78-btn-ghost" href="{{ url('/admin') }}">Open existing Filament CMS <span aria-hidden="true">↗</span></a>
                    @endif
                @else
                    <a class="s78-btn s78-btn-light" href="{{ route('gef.platform.section', ['module'=>'f07', 'section'=>'users']) }}">Explore sample users <span aria-hidden="true">→</span></a>
                    @if(\Illuminate\Support\Facades\Route::has('gef.members.profile'))
<a class="s78-btn s78-btn-ghost" href="{{ route('gef.members.profile') }}">My existing member profile <span aria-hidden="true">↗</span></a>
@endif

                @endif
            </div>
        </div>
        <div class="s78-hero-visual" aria-hidden="true">
            <div class="s78-orbit s78-orbit-outer"></div><div class="s78-orbit s78-orbit-middle"></div>
            <div class="s78-orbit-core">{{ $activeModule === 'f06' ? 'CMS' : 'ACCESS' }}</div>
            <span class="s78-orbit-chip s78-orbit-chip-one">{{ $activeModule === 'f06' ? 'PUBLIC' : 'IDENTITY' }}</span>
            <span class="s78-orbit-chip s78-orbit-chip-two">{{ $activeModule === 'f06' ? 'EDITORIAL' : 'ACCESS' }}</span>
            <span class="s78-orbit-chip s78-orbit-chip-three">{{ $activeModule === 'f06' ? 'CONTENT' : 'AUDIT' }}</span>
        </div>
    </section>
    <div class="s78-metrics" aria-label="Module structure indicators">
        @foreach($experience['metrics'] as $metric)
            <div class="s78-metric"><strong>{{ $metric['value'] }}</strong><div><span>{{ $metric['label'] }}</span><small>{{ $metric['note'] }}</small></div></div>
        @endforeach
    </div>
    @if($activeModule === 'f06')
        <div class="s78-connection-banner" role="note"><span class="s78-connection-dot" aria-hidden="true"></span><div><strong>Existing Public portal & CMS functionality remains in place.</strong><p>The portal at <code>/portal</code>, Filament at <code>/admin</code> and current editorial controls remain unchanged. Administration links appear only for authorized demo administrators.</p></div></div>
    @else
        <div class="s78-connection-banner" role="note"><span class="s78-connection-dot" aria-hidden="true"></span><div><strong>Current security boundary is preserved.</strong><p>The existing <code>gef-demo-cms</code> gate protects every Identity & administration screen. The roles, people, events and permissions below are design examples, not real authorizations.</p></div></div>
    @endif
    <div class="s78-section-heading"><div><span class="s78-overline">MODULE WORKSPACES</span><h2>Choose an area to explore</h2><p>Six complete frontend routes are connected to the common workspace navigation.</p></div><span class="s78-count">06 SCREENS</span></div>
    <nav class="s78-card-grid" aria-label="{{ $module['title'] }} screens">
        @foreach($module['sections'] as $slug => $screen)
            <a class="s78-card" href="{{ route('gef.platform.section',['module'=>$activeModule,'section'=>$slug]) }}">
                <span class="s78-card-top"><small>{{ sprintf('%02d', $loop->iteration) }} / {{ strtoupper($screen['kind']) }}</small><span aria-hidden="true">↗</span></span>
                <h3>{{ $screen['label'] }}</h3><p>{{ $screen['description'] }}</p>
                <span class="s78-card-bottom">Open frontend <span aria-hidden="true">→</span></span>
            </a>
        @endforeach
    </nav>
    <div class="s78-lower-grid">
        <section class="s78-panel" aria-labelledby="s78-journey-heading">
            <div class="s78-panel-header"><div><span class="s78-overline">{{ $activeModule === 'f06' ? 'CONTENT JOURNEY' : 'FUTURE ACCESS JOURNEY' }}</span><h2 id="s78-journey-heading">How the workflow connects</h2></div><span class="s78-panel-mark" aria-hidden="true">↗</span></div>
            <ol class="s78-journey">
                @foreach($experience['journey'] as $step)
                    <li><span class="s78-journey-index">{{ $step['step'] }}</span><div><strong>{{ $step['label'] }}</strong><p>{{ $step['text'] }}</p></div></li>
                @endforeach
            </ol>
        </section>
        <aside class="s78-panel s78-connect" aria-label="Related modules">
            <span class="s78-overline">INTEGRATED BY DESIGN</span><h2>Related workspaces</h2>
            <p>These modules will exchange approved information through shared contracts as backend services become available.</p>
            <div class="s78-link-list">
                @foreach($experience['cross_links'] as $link)
                    <a href="{{ route('gef.platform.module',['module'=>$link['module']]) }}"><span><strong>{{ $link['label'] }}</strong><small>{{ $link['note'] }}</small></span><span aria-hidden="true">↗</span></a>
                @endforeach
            </div>
            <a class="s78-text-link" href="{{ route('gef.platform.home') }}">All GEF modules <span aria-hidden="true">→</span></a>
        </aside>
    </div>
</div>
@endsection
