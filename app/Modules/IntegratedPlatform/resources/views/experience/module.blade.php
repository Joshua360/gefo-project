@extends('gef-integrated-platform::layout')

@section('page_title', $module['title'].' | GEF Workspace')

@section('page_assets')
<link rel="stylesheet" href="{{ asset('gef-integrated-platform/experience.css') }}?v=s04-1">
<script src="{{ asset('gef-integrated-platform/experience.js') }}?v=s04-1" defer></script>
@if(in_array($activeModule, ['f04', 'f05'], true))
<link rel="stylesheet" href="{{ asset('gef-integrated-platform/s05-s06.css') }}?v=s06-1">
@endif
@endsection

@section('content')
<div class="gef-experience" style="--exp-accent: {{ $module['color'] }}">
    <div class="exp-kicker-row"><span class="exp-kicker">{{ $module['short'] }} / MODULE DASHBOARD</span><span class="exp-demo-stamp">ILLUSTRATIVE DATA · NO BACKEND WRITES</span></div>
    <section class="exp-hero" aria-labelledby="exp-module-title">
        <div class="exp-hero-copy">
            <p class="exp-hero-eyebrow">{{ $experience['eyebrow'] }}</p>
            <h1 id="exp-module-title">{{ $experience['headline'] }}</h1>
            <p>{{ $experience['lead'] }}</p>
            <div class="exp-hero-actions">
                <a class="exp-button exp-button-white" href="{{ route('gef.platform.section', ['module'=>$activeModule,'section'=>$experience['feature_link']]) }}">{{ $experience['feature_cta'] }} <span aria-hidden="true">↗</span></a>
                <a class="exp-inline-light" href="{{ route('gef.platform.home') }}">Platform overview <span aria-hidden="true">→</span></a>
            </div>
            <small>{{ $experience['hero_caption'] }}</small>
        </div>
        <div class="exp-hero-graphic" aria-label="{{ $experience['signal'] }}: decorative chart using illustrative values">
            <div class="exp-graphic-top"><span>GEF / {{ $module['short'] }}</span><span>PREVIEW / 01</span></div>
            <p class="exp-graphic-title">{{ $experience['signal'] }}</p>
            <div class="exp-graphic-bars">
                @foreach($experience['bars'] as $bar)
                    <div><span style="height:{{ (int) $bar['value'] }}%"></span><small>{{ $bar['label'] }}</small></div>
                @endforeach
            </div>
            <p class="exp-graphic-foot">Illustrative proportions only · not operational statistics</p>
        </div>
    </section>

    <section class="exp-metric-strip" aria-label="Illustrative module overview">
        @foreach($experience['metrics'] as $metric)
            <div class="exp-metric"><span>{{ $metric['label'] }}</span><strong>{{ $metric['value'] }}</strong><small>{{ $metric['note'] }}</small></div>
        @endforeach
    </section>

    <div class="exp-content-header"><div><span class="exp-section-overline">WORKSPACE DIRECTORY</span><h2>Open a module screen</h2><p>All six destinations are real pages with purpose-built demonstrations.</p></div><span class="exp-section-count">{{ count($module['sections']) }} screens available</span></div>
    <section class="exp-feature-grid" aria-label="{{ $module['title'] }} screens">
        @foreach($module['sections'] as $slug => $screen)
            <a class="exp-feature-card" href="{{ route('gef.platform.section', ['module'=>$activeModule,'section'=>$slug]) }}">
                <div class="exp-feature-index">{{ sprintf('%02d', $loop->iteration) }} <span aria-hidden="true">↗</span></div>
                <strong>{{ $screen['label'] }}</strong><p>{{ $screen['description'] }}</p>
                <span class="exp-feature-meta">{{ strtoupper($screen['kind']) }} VIEW <span aria-hidden="true">→</span></span>
            </a>
        @endforeach
    </section>

    <div class="exp-overview-columns">
        <section class="exp-surface" aria-label="Demonstration activity">
            <div class="exp-surface-header"><div><span class="exp-section-overline">SELECTED DEMO ACTIVITY</span><h2>What's in view</h2></div><span class="exp-pip">Sample feed</span></div>
            <div class="exp-activity-list">
                @foreach($experience['activity'] as $item)
                    <a href="{{ route('gef.platform.section', ['module'=>$activeModule,'section'=>$item['section']]) }}"><span class="exp-activity-marker" aria-hidden="true">{{ sprintf('%02d', $loop->iteration) }}</span><span><strong>{{ $item['label'] }}</strong><small>{{ $item['detail'] }}</small></span><span aria-hidden="true">↗</span></a>
                @endforeach
            </div>
        </section>
        <section class="exp-surface exp-surface-highlight">
            <span class="exp-section-overline">CROSS-MODULE DESIGN</span>
            <h2>{{ $experience['feature_title'] }}</h2><p>{{ $experience['feature_text'] }}</p>
            <div class="exp-crosslinks">
                <a href="{{ route('gef.platform.module', ['module'=>'f01']) }}">Projects</a>
                <a href="{{ route('gef.platform.module', ['module'=>'f02']) }}">Results</a>
                <a href="{{ route('gef.platform.module', ['module'=>'f03']) }}">Documents</a>
            </div>
        </section>
    </div>
</div>
@endsection
