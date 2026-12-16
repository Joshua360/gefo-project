@extends('gef-demo-auth::layout')
@section('title', 'My profile')
@section('content')
<a class="back-link" href="{{ route('gef.members.dashboard') }}">&larr; Members workspace</a>
<section class="workspace-heading"><div><p class="eyebrow">ACCOUNT</p><h1>My profile</h1><p class="muted">Read-only information from your shared Laravel user account.</p></div></section>
<section class="detail-panel">
    <dl class="profile-details">
        <div><dt>Full name</dt><dd>{{ $user->name }}</dd></div>
        <div><dt>Email address</dt><dd>{{ $user->email }}</dd></div>
        <div><dt>Preview access</dt><dd>@can('gef-demo-cms') CMS administrator preview @else Member @endcan</dd></div>
    </dl>
    <p class="muted small">Profile editing, account recovery and formal role administration will be provided by the shared F07 identity module.</p>
</section>
@endsection
