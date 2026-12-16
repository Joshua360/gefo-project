@extends('gef-integrated-platform::layout')

@section('page_title', $module['short'].' '.$module['title'])

@section('content')
<div class="platform-page-header"><div><p class="platform-eyebrow">{{ $module['short'] }} / {{ strtoupper($module['discipline']) }}</p><h1>{{ $module['title'] }}</h1><p>{{ $module['description'] }}</p></div><span class="platform-page-status">FRONTEND PREVIEW</span></div>
<div class="platform-module-intro" style="--module-accent: {{ $module['color'] }}"><div><p class="platform-eyebrow">MODULE DASHBOARD</p><h2>One connected workspace for {{ strtolower($module['short']) }}.</h2><p>This dashboard establishes the information architecture and destinations. Real operational data and write actions will be connected in later backend phases.</p><a href="{{ route('gef.platform.section', ['module'=>$activeModule,'section'=>array_key_first($module['sections'])]) }}" class="platform-button platform-button-light">Open first screen <span aria-hidden="true">→</span></a></div><div class="platform-intro-grid" aria-hidden="true"><div><i></i><i></i></div><div><i></i><i></i></div><div><i></i><i></i></div></div></div>
<div class="platform-facts module-facts"><div class="platform-fact"><span>Workspace</span><strong class="platform-fact-text">{{ $module['short'] }}</strong><small>Integrated platform</small></div><div class="platform-fact"><span>Mapped screens</span><strong>{{ count($module['sections']) }}</strong><small>All links navigable</small></div><div class="platform-fact"><span>Data source</span><strong class="platform-fact-text">Preview</strong><small>No live business data</small></div></div>
<div class="platform-section-heading"><div><p class="platform-eyebrow">MODULE SECTIONS</p><h2>Available screens</h2><p>Select a screen to explore its planned frontend layout.</p></div></div>
<div class="platform-screen-grid">
    @foreach($module['sections'] as $slug => $item)
        <a class="platform-screen-card" href="{{ route('gef.platform.section', ['module'=>$activeModule,'section'=>$slug]) }}"><span class="platform-screen-type">{{ strtoupper($item['kind']) }} LAYOUT</span><span class="platform-screen-corner" aria-hidden="true">↗</span><h3>{{ $item['label'] }}</h3><p>{{ $item['description'] }}</p><span class="platform-screen-enter">Open screen <span aria-hidden="true">→</span></span></a>
    @endforeach
</div>
@if($activeModule === 'f06')
<div class="platform-link-panel"><div><strong>Existing Public portal & CMS work is preserved.</strong><p>The public site and the working Filament CMS continue to run in their existing locations.</p></div><div><a href="{{ route('gef.portal.home') }}" class="platform-button platform-button-outline">Open public portal ↗</a>@if($isAdmin)<a href="{{ url('/admin') }}" class="platform-button platform-button-outline">Open CMS ↗</a>@endif</div></div>
@endif
@endsection
