<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Workspace') | GEF Kenya</title>
    <link rel="stylesheet" href="{{ asset('gef-demo-auth/auth.css') }}?v=3c">
    <script src="{{ asset('gef-demo-auth/workspace.js') }}?v=3c" defer></script>
    <link rel="icon" href="{{ \App\Shared\BrandAssets::favicon() }}">
    <link rel="stylesheet" href="{{ asset('css/gef-brand/identity.css') }}?v=3">
    <script src="{{ asset('js/gef-brand/typeface-preview.js') }}?v=2"></script>
    <link rel="stylesheet" href="{{ asset('css/gef-brand/design-system-v2.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('css/gef-brand/design-polish-v3.css') }}?v=3">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Newsreader:ital,wght@0,400;0,500;0,600;1,400;1,500&amp;family=Urbanist:wght@400;500;600;700;800&amp;display=swap">
    <link rel="stylesheet" href="{{ asset('gef-demo-auth/presentation-refresh.css') }}?v=1">
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
@auth('web')
<div class="app-shell">
    <aside class="sidebar" id="workspace-nav" aria-label="Workspace navigation">
        <a class="wordmark" href="{{ route('gef.members.dashboard') }}">@if($gefLogo = \App\Shared\BrandAssets::logo())<img class="gef-brand-image" src="{{ $gefLogo }}" alt="GEF" decoding="async">@else<span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span>@endif<span><strong>GEF Kenya</strong><small>Projects National Portal</small></span></a>
        <div class="workspace-tag"><span class="status-dot"></span> INTEGRATED PLATFORM</div>
        <nav class="side-nav">
            <p class="nav-label">WORKSPACE</p>
            @foreach (['gef.members.dashboard'=>'Overview','gef.members.projects'=>'Project portfolio','gef.members.notifications'=>'Notifications','gef.members.profile'=>'My profile'] as $name=>$label)
                <a href="{{ route($name) }}" @if(request()->routeIs($name)) aria-current="page" @endif><span class="nav-glyph" aria-hidden="true">{{ ['gef.members.dashboard'=>'▦','gef.members.projects'=>'▤','gef.members.notifications'=>'◉','gef.members.profile'=>'◎'][$name] }}</span>{{ $label }}</a>
            @endforeach
            @can('gef-demo-cms')
                <p class="nav-label">F06 · CONTENT MANAGEMENT</p>
                <a href="{{ route('gef.cms.preview') }}" @if(request()->routeIs('gef.cms.preview')) aria-current="page" @endif><span class="nav-glyph" aria-hidden="true">▦</span>CMS overview</a>
                @foreach (['pages'=>'Pages','news'=>'News & articles','banners'=>'Homepage banners','media'=>'Media library','menus'=>'Navigation menus','publishing'=>'Publishing queue','analytics'=>'Website analytics','settings'=>'Site settings'] as $key=>$label)
                    <a href="{{ route('gef.cms.section', ['section'=>$key]) }}" @if((request()->routeIs('gef.cms.section') && request()->route('section') === $key) || ($key === 'pages' && request()->routeIs('gef.cms.pages.edit'))) aria-current="page" @endif><span class="nav-glyph" aria-hidden="true">{{ ['pages'=>'▤','news'=>'▧','banners'=>'▱','media'=>'▧','menus'=>'☰','publishing'=>'✓','analytics'=>'▥','settings'=>'⚙'][$key] }}</span>{{ $label }}</a>
                @endforeach
            @endcan
        </nav>
        <div class="side-bottom"><a href="{{ route('gef.portal.home') }}">Public website <span aria-hidden="true">↗</span></a><small>Development preview · F07 integration pending</small></div>
    </aside>
    <div class="app-main">
        <header class="topbar">
            <div class="topbar-start"><button class="nav-toggle" type="button" aria-controls="workspace-nav" aria-expanded="false" hidden>☰ <span>Menu</span></button><div class="breadcrumb">GEF Platform <span>/</span> @yield('title', 'Workspace')</div></div>
            <div class="account"><span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span><div class="account-text"><strong>{{ $user->name }}</strong><small>@can('gef-demo-cms') CMS administrator preview @else Member @endcan</small></div><form method="post" action="{{ route('logout') }}">@csrf<button class="button secondary compact" type="submit">Sign out</button></form></div>
        </header>
        <main id="main" class="page-shell workspace-shell">
            <div class="preview-banner"><span class="status-dot"></span><strong>DEVELOPMENT PREVIEW</strong><span>Authentication is live; editorial and operational data are illustrative.</span></div>
            @yield('content')
        </main>
        <footer class="site-footer"><span>GEF Projects National Portal · Kenya</span><span>One shared Laravel platform</span></footer>
    </div>
</div>
@else
<header class="site-header"><div class="header-inner"><a class="wordmark" href="{{ route('gef.portal.home') }}">@if($gefLogo = \App\Shared\BrandAssets::logo())<img class="gef-brand-image" src="{{ $gefLogo }}" alt="GEF" decoding="async">@else<span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span>@endif<span><strong>GEF Kenya</strong><small>Projects National Portal</small></span></a><a class="button secondary compact" href="{{ route('gef.portal.home') }}">Public website ↗</a></div></header>
<main id="main" class="page-shell guest-shell">@yield('content')</main>
<footer class="site-footer guest-footer"><span>GEF Projects National Portal · Kenya</span><span>Development preview · Not a live public service</span></footer>
@endauth
</body>
</html>
