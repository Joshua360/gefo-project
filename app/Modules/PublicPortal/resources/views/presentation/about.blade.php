@extends('gef-portal-preview::layout')
@section('title',$cmsPage->title ?? 'About')
@section('content')
@if(isset($cmsPage) && ($cmsPage->template_key ?? null) === 'about_v1')
    @include('gef-portal-preview::partials.portal-page-sections')
@else
@include('gef-portal-preview::partials.heading',['title'=>'About the portal','subtitle'=>'A shared public information platform for Kenya’s environmental project portfolio.'])
<section class="split-feature"><div><p class="kicker">ONE INTEGRATED PLATFORM</p><h2>Connecting project information to the public.</h2><p>The planned portal brings approved project information, environmental progress, programme news and public reports together. It is part of the shared Laravel platform, not a separate data register.</p><a class="btn" href="{{ route('gef.portal.projects.index') }}">Explore projects <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div><img src="{{ \App\Shared\BrandAssets::image('photo-sustainability') }}" alt="" loading="lazy" decoding="async"></section>
<section class="section"><div class="section-head"><div><p class="kicker">OUR PURPOSE</p><h2>Discover, understand and engage</h2></div></div><div class="grid three">@foreach([['01','Portfolio transparency','Explore projects, cycles and approved funding information in a single place.'],['02','Knowledge and progress','Access published project updates, public reports and environmental insights.'],['03','Public engagement','Find information, participate in moderated discussions and follow programme news.']] as $item)<article class="card feature"><span class="number-icon">{{ $item[0] }}</span><h3>{{ $item[1] }}</h3><p>{{ $item[2] }}</p></article>@endforeach</div></section><section class="resource-band"><div><h2>About GEF and the national focal point</h2><p>Official mandate, institutional descriptions, partner logos and contact information will be added following stakeholder approval.</p></div><span class="pill neutral">Official editorial copy pending</span></section>
@endif
@endsection
