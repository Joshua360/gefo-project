<div class="s78-role-grid">@foreach($screenData['roles'] as $role)
    <article class="s78-role-card"><div class="s78-role-header"><span class="s78-role-code">{{ $role['code'] }}</span><span class="s78-proposal-pill">PROPOSED</span></div><h3>{{ $role['name'] }}</h3><span class="s78-role-scope">{{ $role['scope'] }}</span><p>{{ $role['detail'] }}</p></article>
@endforeach</div>
<a class="s78-text-link" href="{{ route('gef.platform.section',['module'=>'f07','section'=>'permissions']) }}">Explore proposed permission matrix <span aria-hidden="true">→</span></a>
