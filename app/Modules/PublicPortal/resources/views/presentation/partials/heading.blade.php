<div class="breadcrumb"><a href="{{ route('gef.portal.home') }}">Home</a><span aria-hidden="true">/</span><span>{{ $title }}</span></div>
@php($headingPhoto = match(true) {
    request()->routeIs('gef.portal.projects.index','gef.portal.cycles.show','gef.portal.cycles.index') => 'photo-portfolio',
    request()->routeIs('gef.portal.news.index') => 'photo-climate-action-2',
    request()->routeIs('gef.portal.documents') => 'photo-knowledge',
    default => null,
})
<section class="page-heading{{ $headingPhoto ? ' gef-heading-with-photo' : '' }}"><div><p class="kicker">DISCOVER THE PORTFOLIO</p><h1>{{ $title }}</h1><p>{{ $subtitle }}</p></div>@if($headingPhoto)<img class="gef-heading-photo" src="{{ \App\Shared\BrandAssets::image($headingPhoto) }}" alt="" decoding="async">@else<div class="heading-decoration" aria-hidden="true"><i></i><i></i><i></i></div>@endif</section>
