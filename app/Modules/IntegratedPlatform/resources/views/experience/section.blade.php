@extends('gef-integrated-platform::layout')

@section('page_title', $section['label'].' | '.$module['short'])

@section('page_assets')
<link rel="stylesheet" href="{{ asset('gef-integrated-platform/experience.css') }}?v=s04-1">
<script src="{{ asset('gef-integrated-platform/experience.js') }}?v=s04-1" defer></script>
@if(in_array($activeModule, ['f04', 'f05'], true))
<link rel="stylesheet" href="{{ asset('gef-integrated-platform/s05-s06.css') }}?v=s06-1">
<script src="{{ asset('gef-integrated-platform/s05-s06.js') }}?v=s06-1" defer></script>
@endif
@endsection

@section('content')
<div class="gef-experience" style="--exp-accent: {{ $module['color'] }}">
    <div class="exp-kicker-row"><span class="exp-kicker">{{ $module['short'] }} / {{ strtoupper($module['discipline']) }} / {{ strtoupper($screenData['type']) }}</span><span class="exp-demo-stamp">DEMONSTRATION DATA · NO BACKEND WRITES</span></div>
    <div class="exp-page-header">
        <div><h1>{{ $section['label'] }}</h1><p>{{ $screenData['summary'] }}</p></div>
        <a class="exp-button exp-button-outline" href="{{ route('gef.platform.module',['module'=>$activeModule]) }}"><span aria-hidden="true">←</span> Module dashboard</a>
    </div>
    <div class="exp-context-note" role="note"><span class="exp-context-icon" aria-hidden="true">i</span><p><strong>Designed frontend · synthetic records.</strong> Search and drill-down interactions work in this preview. Upload, save, approval, financial and reporting operations are not connected to live services.</p></div>

    @if($record)
        <section class="exp-surface exp-dossier" id="record-detail" aria-labelledby="exp-dossier-title">
            <div class="exp-surface-header"><div><span class="exp-section-overline">{{ $record['code'] }} / PREVIEW DOSSIER</span><h2 id="exp-dossier-title">{{ $record['title'] }}</h2><p>{{ $record['description'] }}</p></div><a class="exp-small-link" href="{{ route('gef.platform.section', ['module'=>$activeModule,'section'=>$activeSection]) }}">Close detail ×</a></div>
            <dl class="exp-dossier-facts">@foreach($record['facts'] as $fact)<div><dt>{{ $fact[0] }}</dt><dd>{{ $fact[1] }}</dd></div>@endforeach</dl>
            @if(!empty($record['milestones']))
                <div class="exp-dossier-steps">@foreach($record['milestones'] as $step)<span>{{ $step }}</span>@endforeach</div>
            @endif
        </section>
    @elseif(request()->has('record'))
        <div class="exp-inline-warning" role="status">The requested demonstration record is not available. Choose an item from the table below.</div>
    @endif

    <div class="exp-main-columns">
        <section class="exp-surface exp-main-surface">
            <div class="exp-surface-header"><div><span class="exp-section-overline">{{ $screenData['overline'] }}</span><h2>{{ $section['label'] }} workspace</h2></div><span class="exp-pip">{{ strtoupper($screenData['type']) }} · PREVIEW</span></div>
            @if($screenData['type'] === 'table')
                @include('gef-integrated-platform::experience.partials.table')
            @elseif($screenData['type'] === 'form')
                @include('gef-integrated-platform::experience.partials.form')
            @elseif($screenData['type'] === 'cards')
                @include('gef-integrated-platform::experience.partials.cards')
            @elseif($screenData['type'] === 'approval-board')
                @include('gef-integrated-platform::experience.partials.approval-board')
            @elseif($screenData['type'] === 'ai-explorer')
                @include('gef-integrated-platform::experience.partials.ai-explorer')
            @elseif($screenData['type'] === 'analytics')
                @include('gef-integrated-platform::experience.partials.analytics')
            @elseif(in_array($screenData['type'], ['timeline','workflow'], true))
                @include('gef-integrated-platform::experience.partials.steps')
            @endif
        </section>
        <aside class="exp-surface exp-rail" aria-label="Screen context and related areas">
            <span class="exp-section-overline">SCREEN CONTEXT</span><h2>Connected by design</h2>
            <p>These are frontend journeys for the integrated GEF application. Official data, rules and authorisation will be connected in each module's backend phase.</p>
            <div class="exp-rail-meta"><span>Interface</span><strong>Frontend-ready</strong></div>
            <div class="exp-rail-meta"><span>Data</span><strong>Sample fixtures</strong></div>
            <div class="exp-rail-meta"><span>Write actions</span><strong>Not enabled</strong></div>
            @if(!empty($screenData['cross_links']))
                <span class="exp-section-overline exp-links-label">RELATED WORKSPACES</span>
                <nav class="exp-side-links" aria-label="Related screens">
                    @foreach($screenData['cross_links'] as $link)
                        <a href="{{ route('gef.platform.section',['module'=>$link['module'],'section'=>$link['section']]) }}">{{ $link['label'] }} <span aria-hidden="true">↗</span></a>
                    @endforeach
                </nav>
            @endif
            <a class="exp-button exp-button-outline exp-rail-return" href="{{ route('gef.platform.home') }}">View all GEF modules <span aria-hidden="true">→</span></a>
        </aside>
    </div>
    <div class="exp-next-strip" aria-label="Other {{ $module['title'] }} screens"><strong>Continue exploring</strong><div>
        @foreach($module['sections'] as $slug=>$item)
            @if($slug !== $activeSection && $loop->iteration <= 6)
                <a href="{{ route('gef.platform.section',['module'=>$activeModule,'section'=>$slug]) }}">{{ $item['label'] }} <span aria-hidden="true">↗</span></a>
            @endif
        @endforeach
    </div></div>
</div>
@endsection
