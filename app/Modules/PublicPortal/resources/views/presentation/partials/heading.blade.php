<div class="breadcrumb"><a href="{{ route('gef.portal.home') }}">Home</a><span aria-hidden="true">/</span><span>{{ $title }}</span></div>
@php
    // Route-specific, fixed public images only; never a user-controlled path.
    $headingPhoto = match (true) {
        request()->routeIs('gef.portal.cycles.*', 'gef.portal.projects.*') => 'photo-land',
        request()->routeIs('gef.portal.news.*') => 'photo-climate-action-2',
        request()->routeIs('gef.portal.gallery') => 'photo-stories',
        request()->routeIs('gef.portal.documents') => 'photo-knowledge',
        request()->routeIs('gef.portal.community') => 'photo-climate-action',
        request()->routeIs('gef.portal.contact') => 'photo-water',
        request()->routeIs('gef.portal.search') => 'photo-portfolio',
        request()->routeIs('gef.portal.help') => 'photo-stories',
        request()->routeIs('gef.portal.about') => 'photo-sustainability',
        default => 'photo-sustainability',
    };
@endphp
<section class="page-heading gef-inner-hero">
    <img class="gef-inner-hero-image" src="{{ \App\Shared\BrandAssets::image($headingPhoto) }}" alt="" decoding="async">
    <div class="gef-inner-hero-content">
        <p class="kicker">GEF KENYA · NATIONAL PORTAL</p>
        <h1>{{ $title }}</h1>
        @if($subtitle)<p>{{ $subtitle }}</p>@endif
    </div>
</section>
