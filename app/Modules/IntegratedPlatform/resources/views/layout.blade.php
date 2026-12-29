<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="color-scheme" content="light">
    <title>@yield('page_title', 'Platform overview') | GEF Integrated Platform</title>
    <link rel="icon" href="{{ \App\Shared\BrandAssets::favicon() }}">
    <link rel="stylesheet" href="{{ asset('gef-integrated-platform/platform.css') }}?v=s01a">
    <script src="{{ asset('gef-integrated-platform/platform.js') }}?v=s01a" defer></script>
    <link rel="stylesheet" href="{{ asset('gef-integrated-platform/s09-s10.css') }}?v=s10-1">
    <link rel="stylesheet" href="{{ asset('gef-integrated-platform/client-page-flow.css') }}?v=1">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Newsreader:ital,wght@0,400;0,500;0,600;1,400;1,500&amp;family=Urbanist:wght@400;500;600;700;800&amp;display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('gef-integrated-platform/presentation-refresh.css') }}?v=1">
    <script src="{{ asset('gef-integrated-platform/s09-s10.js') }}?v=s10-1" defer></script>
    @yield('page_assets')
</head>
<body class="gef-platform">
<a class="skip-link" href="#main">Skip to content</a>
<div class="platform-shell">
    <div class="platform-overlay" id="platform-overlay" hidden></div>
    <aside class="platform-sidebar" id="platform-sidebar" aria-label="Integrated platform modules">
        <div class="platform-brand">
            <a href="{{ route('gef.platform.home') }}" aria-label="GEF Integrated Platform home">
                @if($logo = \App\Shared\BrandAssets::logo())
                    <img class="platform-logo" src="{{ $logo }}" alt="GEF logo" width="80">
                @else
                    <span class="platform-monogram" aria-hidden="true">GEF</span>
                @endif
                <span class="platform-brand-name"><strong>GEF Kenya</strong><small>Integrated platform</small></span>
            </a>
        </div>
        <div class="platform-nav-scroll">
            <div class="platform-sidebar-label">PLATFORM WORKSPACE</div>
            @php($gefModuleIcons = [
                'f00' => 'fa-gauge-high', 'f01' => 'fa-folder-tree',
                'f02' => 'fa-chart-line', 'f03' => 'fa-folder-open',
                'f04' => 'fa-diagram-project', 'f05' => 'fa-chart-pie',
                'f06' => 'fa-globe', 'f07' => 'fa-users-gear',
            ])
            <nav class="platform-primary-nav" aria-label="Modules">
                @foreach($modules as $key => $item)
                    @if(!($item['admin_only'] ?? false) || $isAdmin)
                        <a href="{{ $key === 'f00' ? route('gef.platform.home') : route('gef.platform.module', ['module' => $key]) }}"
                           class="platform-module-link {{ $activeModule === $key ? 'is-active' : '' }}"
                           @if($activeModule === $key && $activeSection === null) aria-current="page" @endif>
                            <span class="platform-module-code" aria-hidden="true"><i class="fa-solid {{ $gefModuleIcons[$key] ?? 'fa-circle-dot' }}"></i></span>
                            <span>{{ $item['short'] }}</span>
                        </a>
                    @endif
                @endforeach
            </nav>
            @if($activeModule !== 'f00')
                <div class="platform-sidebar-label platform-section-label">{{ $module['short'] }} · Navigation</div>
                <nav class="platform-section-nav" aria-label="{{ $module['title'] }} screens">
                    @foreach($module['sections'] as $slug => $item)
                        <a href="{{ route('gef.platform.section', ['module' => $activeModule, 'section' => $slug]) }}"
                           class="{{ $activeSection === $slug ? 'is-active' : '' }}"
                           @if($activeSection === $slug) aria-current="page" @endif>
                            <span class="section-bullet" aria-hidden="true"></span>{{ $item['label'] }}
                        </a>
                    @endforeach
                </nav>
            @endif
        </div>
        <div class="platform-sidebar-bottom">
            @if(\Illuminate\Support\Facades\Route::has('gef.members.dashboard'))
<a href="{{ route('gef.members.dashboard') }}">Member workspace <span aria-hidden="true">↗</span></a>
@endif

            <a href="{{ route('gef.portal.home') }}">Public portal <span aria-hidden="true">↗</span></a>
            @if($isAdmin)
                <a href="{{ app()->environment(['local', 'testing']) ? 'http://localhost:8075/portal/wp-admin/' : url('/admin') }}">CMS <span aria-hidden="true">↗</span></a>
            @endif
            <p>Frontend demonstration only. Production identity and workflow permissions remain pending.</p>
        </div>
    </aside>
    <div class="platform-content-shell">
        <header class="platform-topbar">
            <div class="platform-topbar-start">
                <button type="button" class="platform-menu-button" id="platform-menu-toggle" aria-controls="platform-sidebar" aria-expanded="false"><i class="fa-solid fa-bars" aria-hidden="true"></i> <span>Menu</span></button>
                <div class="platform-crumbs"><a href="{{ route('gef.platform.home') }}">GEF Platform</a><span>/</span><a href="{{ $activeModule === 'f00' ? route('gef.platform.home') : route('gef.platform.module', ['module' => $activeModule]) }}">{{ $module['short'] }}</a>@if($activeSection)<span>/</span><span>{{ $section['label'] }}</span>@endif</div>
            </div>
            <div class="s09-topbar-tools" aria-label="Platform navigation tools">
                <button class="s09-jump-trigger" type="button" data-s09-open aria-haspopup="dialog" aria-controls="s09-command-dialog" title="Jump to a module or screen (Ctrl+K)"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Find screen <kbd>Ctrl K</kbd></button>
            </div>
            <div class="platform-topbar-user">
                <span class="platform-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) $user->name, 0, 1)) }}</span>
                <span class="platform-account"><strong>{{ $user->name }}</strong><small>{{ $isAdmin ? 'Local demonstration administrator' : 'Authenticated member' }}</small></span>
                <form action="{{ route('logout') }}" method="post">@csrf<button type="submit" class="platform-signout"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Sign out</button></form>
            </div>
        </header>
        <main id="main" class="platform-main">
            <div class="platform-notice" role="note"><span class="platform-notice-dot" aria-hidden="true"></span><strong>FRONTEND PREVIEW</strong> <span>All screens in this workspace are read-only demonstrations, not live project or administrative data.</span></div>
            @yield('content')
        </main>
        <footer class="platform-footer"><span>GEF Projects National Portal · Kenya</span><span>One integrated GEF platform</span></footer>
    </div>
</div>
<dialog class="s09-dialog" id="s09-command-dialog" aria-labelledby="s09-dialog-title" aria-describedby="s09-dialog-intro">
    <div class="s09-dialog-head">
        <div><span class="s09-eyebrow">GLOBAL NAVIGATION</span><h2 id="s09-dialog-title">Find any GEF screen</h2><p id="s09-dialog-intro">Search the system-wide frontend. Demonstration data only.</p></div>
        <form method="dialog"><button type="submit" class="s09-dialog-close" aria-label="Close screen finder">✕</button></form>
    </div>
    <label class="s09-search-label" for="s09-command-search">Search by module, function or screen name</label>
    <input class="s09-command-input" type="search" id="s09-command-search" data-s09-search placeholder="e.g. projects, approvals, documents, users" autocomplete="off">
    <p class="s09-search-count" role="status" aria-live="polite" data-s09-results></p>
    <div class="s09-command-results" role="list">
        <a role="listitem" data-s09-item href="{{ route('gef.platform.home') }}"><span class="s09-item-code">GEF</span><span><strong>Integration dashboard</strong><small>Platform overview</small></span><span aria-hidden="true">↗</span></a>
        @foreach($modules as $key => $item)
            @if(!($item['admin_only'] ?? false) || $isAdmin)
                @if($key !== 'f00')
                <a role="listitem" data-s09-item href="{{ route('gef.platform.module', ['module' => $key]) }}"><span class="s09-item-code">{{ mb_strtoupper(mb_substr($item['short'], 0, 1)) }}</span><span><strong>{{ $item['title'] }}</strong><small>Module dashboard</small></span><span aria-hidden="true">↗</span></a>
                @endif
                @if($key !== 'f00')
                    @foreach($item['sections'] as $slug => $screen)
                        <a role="listitem" data-s09-item href="{{ route('gef.platform.section', ['module' => $key, 'section' => $slug]) }}"><span class="s09-item-code">{{ mb_strtoupper(mb_substr($item['short'], 0, 1)) }}</span><span><strong>{{ $screen['label'] }}</strong><small>{{ $item['title'] }}</small></span><span aria-hidden="true">↗</span></a>
                    @endforeach
                @endif
            @endif
        @endforeach
    </div>
    <p class="s09-command-empty" data-s09-empty hidden>No matching screens. Try a broader term.</p>
    <div class="s09-dialog-foot"><span>↵ Open highlighted destination</span><span>Esc Close</span></div>
</dialog>
</body>
</html>
