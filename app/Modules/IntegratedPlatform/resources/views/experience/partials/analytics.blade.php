<div class="exp-insight-kpis">
    @foreach($screenData['metrics'] as $metric)
        <div><span>{{ $metric['label'] }}</span><strong>{{ $metric['value'] }}</strong><small>Illustrative value</small></div>
    @endforeach
</div>
<div class="exp-chart-panel" role="img" aria-label="Illustrative horizontal bar comparison; values are demonstration data only">
    <div class="exp-chart-header"><strong>Example distribution</strong><span>SAMPLE VALUES ONLY</span></div>
    @foreach($screenData['bars'] as $bar)
        <div class="exp-chart-row"><span>{{ $bar['label'] }}</span><div class="exp-chart-track"><i style="width: {{ (int) $bar['value'] }}%"></i></div><strong>{{ $bar['value'] }}%</strong></div>
    @endforeach
</div>
<div class="exp-insight-note"><strong>When connected to live services</strong><p>{{ $screenData['insight'] }}</p></div>
