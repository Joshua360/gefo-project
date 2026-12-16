<div class="exp-collection-grid">
    @foreach($screenData['cards'] as $card)
        <article class="exp-collection-card"><span class="exp-card-ordinal">{{ sprintf('%02d', $loop->iteration) }}</span><span class="exp-mini-tag">{{ $card['tag'] }}</span><h3>{{ $card['title'] }}</h3><p>{{ $card['text'] }}</p><div class="exp-card-meta">{{ $card['meta'] }}</div></article>
    @endforeach
</div>
<p class="exp-soft-footnote">These are presentation examples, not actual approved programme classifications, funding decisions or evaluation findings.</p>
