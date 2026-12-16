@extends('gef-demo-auth::layout')
@section('title', 'Members workspace')
@section('content')
<section class="workspace-heading"><div><p class="eyebrow">MEMBERS WORKSPACE</p><h1>Welcome, {{ $user->name }}</h1><p class="muted">Your shared workspace for project delivery, monitoring and information.</p></div><span class="pill success">Authenticated session</span></section>
<section class="hero-panel"><div><p class="eyebrow pale">ONE INTEGRATED GEF PLATFORM</p><h2>Environmental action.<br>One connected workspace.</h2><p>Access the public portfolio, project information and approved resources from a single account.</p><a class="button light" href="{{ route('gef.members.projects') }}">Explore project portfolio →</a></div><div class="hero-art" aria-hidden="true"></div></section>
<div class="metric-grid">
    <article class="metric"><span>Account status</span><strong class="metric-word">Active</strong><small>Live authenticated user</small></article>
    <article class="metric"><span>Functional modules</span><strong>7</strong><small>Shared platform architecture</small></article>
    <article class="metric"><span>Project assignments</span><strong>—</strong><small>Awaiting F01 access integration</small></article>
    <article class="metric"><span>Notifications</span><strong>—</strong><small>Awaiting F04 notification service</small></article>
</div>
<section class="section-head"><div><p class="eyebrow">QUICK ACCESS</p><h2>Workspace tools</h2></div></section>
<div class="card-grid">
    <a class="feature-card" href="{{ route('gef.members.projects') }}"><span class="tile-icon">F01</span><h3>Project portfolio</h3><p>Browse the public project catalogue. Assigned projects will follow with F07.</p><span class="card-link">Explore projects →</span></a>
    <a class="feature-card" href="{{ route('gef.members.notifications') }}"><span class="tile-icon blue">F04</span><h3>Notifications</h3><p>Preview the shared approval and reporting notification interface.</p><span class="card-link">View notifications →</span></a>
    @can('gef-demo-cms')<a class="feature-card" href="{{ route('gef.cms.preview') }}"><span class="tile-icon gold">F06</span><h3>Content management</h3><p>Explore the editorial tools, content previews and publishing queue.</p><span class="card-link">Open CMS preview →</span></a>@else<a class="feature-card" href="{{ route('gef.portal.documents') }}"><span class="tile-icon gold">F03</span><h3>Public documents</h3><p>Explore the published-document catalogue preview.</p><span class="card-link">View documents →</span></a>@endcan
</div>
<section class="section-head"><div><p class="eyebrow">PLATFORM ARCHITECTURE</p><h2>Integrated modules</h2></div><span class="muted small">Shared Laravel application · PostgreSQL</span></section>
<div class="module-grid">
    @foreach (['F01'=>'Project management','F02'=>'Monitoring & evaluation','F03'=>'Document management','F04'=>'Business workflows','F05'=>'Analytics & intelligence','F06'=>'Public portal & CMS','F07'=>'Identity & administration'] as $code=>$name)
        <article class="module-card"><span class="module-code">{{ $code }}</span><div><strong>{{ $name }}</strong><small>{{ $code === 'F06' ? 'Public interface preview' : ($code === 'F07' ? 'Shared login scaffold' : 'Integration planned') }}</small></div></article>
    @endforeach
</div>
@endsection
