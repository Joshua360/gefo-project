<div class="s78-settings-grid">@foreach($screenData['cards'] as $card)
    <article class="s78-settings-card"><span class="s78-proposal-pill">DESIGN ONLY</span><h3>{{ $card['label'] }}</h3><strong>{{ $card['value'] }}</strong><p>{{ $card['detail'] }}</p></article>
@endforeach</div><div class="s78-rule-note">No controls on this page save settings or change the current authentication configuration.</div>
