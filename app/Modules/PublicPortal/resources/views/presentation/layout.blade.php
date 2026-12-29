<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="description" content="{{ $siteSettings['seo_description'] ?? 'Explore Kenya’s environmental project portfolio, project cycles, public information and resources.' }}">
    <title>@yield('title', 'Home') | {{ $siteSettings['seo_title'] ?? $siteSettings['site_name'] ?? 'GEF Kenya' }} — Development preview</title>
    <link rel="stylesheet" href="{{ asset('gef-portal-preview/portal.css') }}?v=3ab">
    <script src="{{ asset('gef-portal-preview/portal.js') }}?v=3ab" defer></script>
    <link rel="icon" href="{{ \App\Shared\BrandAssets::favicon() }}">
    <link rel="stylesheet" href="{{ asset('css/gef-brand/identity.css') }}?v=3">
    <script src="{{ asset('js/gef-brand/typeface-preview.js') }}?v=2"></script>
    <link rel="stylesheet" href="{{ asset('css/gef-brand/design-system-v2.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('css/gef-brand/design-polish-v3.css') }}?v=3">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Newsreader:ital,wght@0,400;0,500;0,600;1,400;1,500&amp;family=Urbanist:wght@400;500;600;700;800&amp;display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('gef-portal-preview/presentation-refresh.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('gef-portal-preview/cms-blocks.css') }}?v=3">
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<div class="utility"><div class="wrap utility-inner"><span>KENYA · NATIONAL ENVIRONMENTAL PORTFOLIO</span><div><a href="{{ route('gef.portal.help') }}">Help &amp; FAQs</a><a href="{{ route('gef.portal.sitemap') }}">Sitemap</a></div></div></div>
<header class="site-header">
    <div class="wrap masthead">
        <a class="brand" href="{{ route('gef.portal.home') }}">@if($gefLogo = \App\Shared\BrandAssets::logo())<img class="gef-brand-image" src="{{ $gefLogo }}" alt="GEF" decoding="async">@else<span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span>@endif<span><strong>@if(!empty($siteSettings['site_name'])){{ $siteSettings['site_name'] }}@else GEF <b>Kenya</b>@endif</strong><small>{{ $siteSettings['tagline'] ?? 'Projects National Portal' }}</small></span></a>
        <form class="header-search" method="get" action="{{ route('gef.portal.search') }}"><label class="sr-only" for="header-search">Search the portal</label><input id="header-search" name="q" type="search" placeholder="Search projects, reports and news" maxlength="120"><button class="btn subtle" type="submit" aria-label="Search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button></form>
        <div class="account">
            @auth('web')
                @if (\Illuminate\Support\Facades\Route::has('gef.platform.home'))<a class="btn" href="{{ route('gef.platform.home') }}">Platform workspace <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>@endif
                @if (\Illuminate\Support\Facades\Route::has('logout'))<form method="post" action="{{ route('logout') }}">@csrf<button class="btn subtle" type="submit">Sign out</button></form>@endif
            @else
                @if (\Illuminate\Support\Facades\Route::has('login'))<a class="btn" href="{{ route('login') }}">Members login <i class="fa-solid fa-arrow-right-to-bracket" aria-hidden="true"></i></a>@endif
            @endauth
        </div>
        <button type="button" class="nav-toggle" aria-controls="primary-nav" aria-expanded="false" hidden><i class="fa-solid fa-bars" aria-hidden="true"></i> Menu</button>
    </div>
    <div class="nav-band"><nav id="primary-nav" class="wrap nav" aria-label="Primary navigation">
        @if(isset($headerMenu))
            @foreach($headerMenu as $item)
                @include('gef-portal-preview::partials.cms-menu-link',['item'=>$item])
            @endforeach
        @else
        @foreach (['Home'=>'home','About'=>'about','GEF cycles'=>'cycles.index','Projects'=>'projects.index','News & media'=>'news.index','Gallery'=>'gallery','Documents'=>'documents','Community'=>'community','Contact'=>'contact'] as $label=>$name)
            <a href="{{ route('gef.portal.'.$name) }}" @if(request()->routeIs('gef.portal.'.$name) || ($name === 'home' && request()->routeIs('gef.portal.entry')) || ($name === 'projects.index' && request()->routeIs('gef.portal.projects.show')) || ($name === 'cycles.index' && request()->routeIs('gef.portal.cycles.show')) || ($name === 'news.index' && request()->routeIs('gef.portal.news.show'))) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
        @endif
    </nav></div>
</header>
<div class="preview-strip"><div class="wrap"><span class="preview-dot"></span><strong>DEVELOPMENT PREVIEW</strong><span>Local CMS publications, sample data and illustrative content · Not official publications.</span></div></div>
<main id="main" class="wrap main">@yield('content')</main>
<footer class="site-footer"><div class="wrap"><div class="footer-grid"><div>@if($gefLogo = \App\Shared\BrandAssets::logo())<img class="gef-footer-logo" src="{{ $gefLogo }}" alt="GEF" loading="lazy">@endif<span class="footer-brand">{{ $siteSettings['site_name'] ?? 'GEF Kenya' }}</span><p>{{ $siteSettings['footer_text'] ?? 'One integrated platform for environmental information.' }}</p><span class="footer-label">Development preview</span></div>@if(isset($footerMenu))<div><h2>Explore</h2><nav aria-label="Footer navigation">@foreach($footerMenu as $item) @include('gef-portal-preview::partials.cms-menu-link',['item'=>$item]) @endforeach</nav></div><div><h2>Contact</h2>@include('gef-portal-preview::partials.cms-contacts')</div>@else<div><h2>Discover</h2><nav aria-label="Explore the portfolio"><a href="{{ route('gef.portal.cycles.index') }}">Project cycles</a><a href="{{ route('gef.portal.projects.index') }}">All projects</a><a href="{{ route('gef.portal.documents') }}">Documents</a><a href="{{ route('gef.portal.news.index') }}">News &amp; media</a></nav></div><div><h2>Information</h2><nav aria-label="Footer navigation"><a href="{{ route('gef.portal.about') }}">About</a><a href="{{ route('gef.portal.gallery') }}">Gallery</a><a href="{{ route('gef.portal.help') }}">Help &amp; FAQs</a><a href="{{ route('gef.portal.sitemap') }}">Sitemap</a><a href="{{ route('gef.portal.contact') }}">Contact</a></nav></div>@endif<div><h2>One shared platform</h2>@if(!isset($footerMenu)) @include('gef-portal-preview::partials.cms-contacts') @endif<p class="footer-note">Official branding, photograph permissions and verified project data remain subject to stakeholder sign-off.</p>@foreach(\App\Modules\PublicPortal\Services\Cms\CmsSiteConfiguration::SOCIALS as $key=>$label) @if(\App\Modules\PublicPortal\Services\Cms\CmsSiteConfiguration::httpsUrl($siteSettings['social_'.$key] ?? null))<p><a href="{{ $siteSettings['social_'.$key] }}" target="_blank" rel="noopener noreferrer">{{ $label }}</a></p>@endif @endforeach</div></div><div class="footer-bottom"><span>GEF Projects National Portal · Kenya</span><span>Images are illustrative, not project evidence.</span><a href="#main">Back to top ↑</a></div></div></footer>
</body></html>
