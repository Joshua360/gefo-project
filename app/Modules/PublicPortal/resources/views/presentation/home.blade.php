@extends('gef-portal-preview::layout')
@section('title',$cmsPage->title ?? 'Home')
@section('content')
@if(!empty($cmsPreview))
    <div class="gef-cms-preview-notice" role="status">PRIVATE DRAFT PREVIEW · This homepage revision is not the public version.</div>
@endif
@if(!empty($cmsPage) && ($cmsPage->template_key ?? 'standard') === \App\Modules\PublicPortal\Services\Cms\HomePageTemplate::KEY)
    @foreach($cmsPage->content_blocks ?? [] as $block)
        @include('gef-portal-preview::partials.home-block', ['block' => $block])
    @endforeach
@else
@if(!empty($banners))
    @foreach($banners as $banner)
        @include('gef-portal-preview::partials.cms-banner',['banner'=>$banner,'firstBanner'=>$loop->first])
    @endforeach
@elseif(!empty($cmsPage))
    @include('gef-portal-preview::partials.heading',['title'=>$cmsPage->title,'subtitle'=>$cmsPage->summary ?? ''])
@else
<section class="hero gef-home-hero"><div class="hero-copy"><p class="kicker light"><span class="accent-rule"></span> ENVIRONMENTAL PROJECTS · KENYA</p><h1>Investing in a<br> sustainable <em>future.</em></h1><p>Explore Kenya’s GEF project portfolio, environmental priorities, investments and progress through one integrated national platform.</p><div class="actions"><a class="btn gold" href="{{ route('gef.portal.projects.index') }}">Explore projects <span aria-hidden="true"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></a><a class="btn outline" href="{{ route('gef.portal.about') }}">About the portal</a></div><div class="hero-note">One platform. Shared information. Public access.</div></div><div class="hero-art"><img src="{{ \App\Shared\BrandAssets::image('photo-sustainability') }}" alt="" fetchpriority="high" decoding="async"><span class="hero-art-note">ILLUSTRATIVE IMAGE</span></div></section>
@endif
@if(!empty($cmsPage))
    @include('gef-portal-preview::partials.cms-page-body')
@endif
<section class="stats-section" aria-label="Sample portfolio statistics"><div class="stats-intro"><span class="kicker">AT A GLANCE</span><h2>Portfolio in numbers</h2><span class="muted small">Illustrative figures</span></div><div class="stats-grid"><div class="stat"><span>Projects in sample</span><strong>{{ $summary->projectCount }}</strong><small>Project catalogue</small></div><div class="stat"><span>Cycles represented</span><strong>{{ $summary->representedCycleCount }}</strong><small>Sample records</small></div><div class="stat"><span>GEF grant · USD</span><strong class="money">@include('gef-portal-preview::partials.money',['amount'=>$summary->gefGrantUsd])</strong><small>Demonstration total</small></div><div class="stat"><span>Co-financing · USD</span><strong class="money">@include('gef-portal-preview::partials.money',['amount'=>$summary->coFinancingUsd])</strong><small>Demonstration total</small></div></div></section>
<section class="section"><div class="section-head"><div><p class="kicker">OUR ENVIRONMENTAL PRIORITIES</p><h2>Focus areas</h2><p>Explore projects by their environmental theme.</p></div><a class="text-link" href="{{ route('gef.portal.projects.index') }}">Explore all projects <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div><div class="focal-grid">@foreach([['Biodiversity','forest','01','photo-stories'],['Climate Change','climate','02','photo-solar'],['International Waters','waters','03','photo-water'],['Land Degradation','land','04','photo-land'],['Chemicals & Waste','circular','05','circular']] as $area)<a class="focal-card gef-photo-focal focal-{{ $area[1] }}" href="{{ route('gef.portal.projects.index',['focal'=>$area[0]]) }}"><img class="gef-focal-image" src="{{ \App\Shared\BrandAssets::image($area[3]) }}" alt="" loading="lazy" decoding="async"><span class="focal-index">{{ $area[2] }}</span><span class="focal-name">{{ $area[0] }}</span><span class="focal-arrow" aria-hidden="true"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></a>@endforeach</div></section>
<section class="section"><div class="section-head"><div><p class="kicker">PROJECT PORTFOLIO</p><h2>Discover the projects</h2><p>Illustrative records showing the future project discovery experience.</p></div><a class="btn subtle" href="{{ route('gef.portal.projects.index') }}">View all projects <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div><div class="grid three">@forelse($projects as $project) @include('gef-portal-preview::partials.project-card') @empty <p class="empty">No project records available.</p> @endforelse</div></section>
<section class="cycle-banner gef-photo-cycle"><img class="gef-cycle-image" src="{{ \App\Shared\BrandAssets::image('photo-sustainability') }}" alt="" loading="lazy" decoding="async"><div><p class="kicker light">PROJECT CYCLES</p><h2>Follow the portfolio across GEF cycles.</h2><p>Explore the eight cycle labels in the implementation plan, and the project information available in each.</p></div><a class="btn gold" href="{{ route('gef.portal.cycles.index') }}">Browse cycles <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></section>
<section class="section"><div class="section-head"><div><p class="kicker">LATEST FROM THE PLATFORM</p><h2>News &amp; media</h2><p>Preview of programme updates, stories and announcements.</p></div><a class="text-link" href="{{ route('gef.portal.news.index') }}">All news <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div><div class="grid three">@foreach($articles as $article) @include('gef-portal-preview::partials.article-card') @endforeach</div></section>
<section class="resource-band"><div><p class="kicker">PUBLIC RESOURCES</p><h2>Information at your fingertips</h2><p>Find project records, report metadata and help navigating the portal.</p></div><div class="actions"><a class="btn" href="{{ route('gef.portal.documents') }}">Browse documents <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a><a class="btn subtle" href="{{ route('gef.portal.help') }}">Get help</a></div></section>
@endif
@endsection
