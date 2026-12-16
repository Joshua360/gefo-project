<div class="s78-gateway-group"><div class="s78-group-label"><span class="s78-small-icon" aria-hidden="true">◎</span><div><h3>Public website</h3><p>Available to all visitors via the existing /portal routes</p></div></div><div class="s78-destination-list">
    @foreach($screenData['public_links'] as $link)
        <a href="{{ url($link['url']) }}" class="s78-destination"><div><strong>{{ $link['label'] }}</strong><p>{{ $link['description'] }}</p><code>{{ $link['url'] }}</code></div><span class="s78-live-pill">PUBLIC</span><span aria-hidden="true">↗</span></a>
    @endforeach
</div></div>
<div class="s78-gateway-group"><div class="s78-group-label"><span class="s78-small-icon s78-icon-admin" aria-hidden="true">▣</span><div><h3>Editorial administration</h3><p>Existing Filament CMS and local editorial previews</p></div></div>
    @if($isAdmin)
        <div class="s78-destination-list">
            @foreach($screenData['admin_links'] as $link)
                <a href="{{ url($link['url']) }}" class="s78-destination"><div><strong>{{ $link['label'] }}</strong><p>{{ $link['description'] }}</p><code>{{ $link['url'] }}</code></div><span class="s78-admin-pill">ADMIN</span><span aria-hidden="true">↗</span></a>
            @endforeach
        </div>
    @else
        <div class="s78-locked" role="note"><strong>Administrator access required</strong><p>CMS management links are hidden for this signed-in account. Your public portal links above remain available.</p></div>
    @endif
</div>
<div class="s78-process"><span class="s78-overline">CONTENT JOURNEY · EXISTING AND PROPOSED STAGES</span><ol>
    @foreach($screenData['process'] as $step)
        <li><span>{{ sprintf('%02d',$loop->iteration) }}</span><strong>{{ $step }}</strong></li>
    @endforeach
</ol></div>
