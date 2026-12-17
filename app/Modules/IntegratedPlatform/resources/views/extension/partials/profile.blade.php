<div class="s78-current-profile"><span class="s78-profile-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) $user->name,0,1)) }}</span><div><span class="s78-overline">CURRENT SIGNED-IN SESSION</span><h3>{{ $user->name }}</h3><p>Local demonstration administrator · confirmed by existing application gate</p></div><span class="s78-live-pill">SESSION</span></div>
<div class="s78-profile-fields"><div><span>Display name</span><strong>{{ $user->name }}</strong></div><div><span>Current login email</span><strong>{{ $user->email }}</strong></div><div><span>Workspace authorization</span><strong>{{ $isAdmin ? 'gef-demo-cms permitted' : 'not permitted' }}</strong></div><div><span>Production Identity & administration profile</span><strong>Not yet connected</strong></div></div>
@if(\Illuminate\Support\Facades\Route::has('gef.members.profile'))
<a class="s78-btn s78-btn-primary" href="{{ route('gef.members.profile') }}">Open existing member profile <span aria-hidden="true">↗</span></a>
@endif
<p class="s78-muted">Identity edits, password operations and entitlement changes are deliberately absent from this preview.</p>
