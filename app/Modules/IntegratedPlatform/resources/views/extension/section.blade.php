@extends('gef-integrated-platform::layout')

@section('page_title', $section['label'].' | '.$module['short'])

@section('page_assets')
<link rel="stylesheet" href="{{ asset('gef-integrated-platform/s07-s08.css') }}?v=s08-1">
<script src="{{ asset('gef-integrated-platform/s07-s08.js') }}?v=s08-1" defer></script>
@endsection

@section('content')
<div class="s78" style="--s78-accent: {{ $module['color'] }}">
    <div class="s78-prehead"><span>{{ $module['short'] }} / {{ strtoupper($module['discipline']) }} / {{ $screenData['overline'] }}</span><span class="s78-tag">{{ $activeModule === 'f06' ? 'CONNECTED ROUTES' : 'SYNTHETIC DATA' }}</span></div>
    <section class="s78-page-hero" aria-labelledby="s78-page-heading">
        <div><span class="s78-overline">{{ $section['label'] }}</span><h1 id="s78-page-heading">{{ $screenData['headline'] }}</h1><p>{{ $screenData['lead'] }}</p></div>
        <a class="s78-btn s78-btn-outline" href="{{ route('gef.platform.module',['module'=>$activeModule]) }}">← Module dashboard</a>
    </section>
    <div class="s78-info" role="note"><span aria-hidden="true">ⓘ</span><p>@if($activeModule === 'f06')<strong>Existing features, not a replacement CMS.</strong> Public and authorized administration links open the original routes. Backend publication and approvals are not expanded by this phase.@else<strong>Read-only identity demonstration.</strong> Sample people, role assignments, event histories and permissions are fictional and are not stored in PostgreSQL or enforced by the application.@endif</p></div>
    <div class="s78-section-grid">
        <section class="s78-panel s78-section-primary" aria-labelledby="s78-section-content-heading">
            <div class="s78-panel-header"><div><span class="s78-overline">{{ $activeModule === 'f06' ? 'AVAILABLE DESTINATIONS' : 'INTERFACE PREVIEW' }}</span><h2 id="s78-section-content-heading">{{ $section['label'] }}</h2></div><span class="s78-panel-mark" aria-hidden="true">▦</span></div>
            @if($screenData['kind'] === 'gateway')
                @include('gef-integrated-platform::extension.partials.gateway')
            @elseif($screenData['kind'] === 'directory')
                @include('gef-integrated-platform::extension.partials.directory')
            @elseif($screenData['kind'] === 'roles')
                @include('gef-integrated-platform::extension.partials.roles')
            @elseif($screenData['kind'] === 'matrix')
                @include('gef-integrated-platform::extension.partials.matrix')
            @elseif($screenData['kind'] === 'profile')
                @include('gef-integrated-platform::extension.partials.profile')
            @elseif($screenData['kind'] === 'timeline')
                @include('gef-integrated-platform::extension.partials.audit')
            @elseif($screenData['kind'] === 'settings')
                @include('gef-integrated-platform::extension.partials.settings')
            @endif
        </section>
        <aside class="s78-panel s78-aside" aria-label="Integration and access context">
            <span class="s78-overline">{{ $activeModule === 'f06' ? 'MODULE CONNECTION' : 'IMPLEMENTATION BOUNDARY' }}</span>
            <h2>{{ $activeModule === 'f06' ? 'One shared platform' : 'Access by design' }}</h2>
            <p>{{ $screenData['integration'] ?? $screenData['aside'] ?? '' }}</p>
            <div class="s78-rule"><span>Workspace</span><strong>{{ $module['short'] }}</strong></div>
            <div class="s78-rule"><span>Access</span><strong>{{ $activeModule === 'f07' ? 'Demo admin only' : 'Authenticated member' }}</strong></div>
            <div class="s78-rule"><span>Data</span><strong>{{ $activeModule === 'f07' ? 'Synthetic examples' : 'Existing Public portal & CMS routes' }}</strong></div>
            <div class="s78-rule"><span>New writes</span><strong>None</strong></div>
            <div class="s78-aside-links"><a href="{{ route('gef.platform.module',['module'=>$activeModule]) }}">{{ $module['short'] }} dashboard <span aria-hidden="true">↗</span></a><a href="{{ route('gef.platform.home') }}">All GEF modules <span aria-hidden="true">↗</span></a></div>
        </aside>
    </div>
    <nav class="s78-next" aria-label="Continue to another screen"><strong>Continue exploring</strong><div>
        @foreach($module['sections'] as $slug=>$entry)
            @if($slug !== $activeSection)
                <a href="{{ route('gef.platform.section',['module'=>$activeModule,'section'=>$slug]) }}">{{ $entry['label'] }} <span aria-hidden="true">↗</span></a>
            @endif
        @endforeach
    </div></nav>
</div>
@endsection
