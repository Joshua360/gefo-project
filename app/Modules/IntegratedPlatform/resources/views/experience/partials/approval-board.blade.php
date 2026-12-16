<section class="exp-sx-stage-legend" aria-label="Approval preview boundaries">
    <div><strong>Workflow stages</strong><p>Open a card to inspect its sample request dossier. Approval, reassignment and drag-and-drop are intentionally disabled.</p></div>
    <span>SIMULATED QUEUE</span>
</section>
<div class="exp-sx-board" aria-label="Illustrative approval stages">
    @foreach($screenData['lanes'] as $lane)
        <section class="exp-sx-lane" aria-labelledby="exp-sx-lane-{{ $loop->index }}">
            <header class="exp-sx-lane-head"><span class="exp-sx-stage-dot" aria-hidden="true"></span><div><h3 id="exp-sx-lane-{{ $loop->index }}">{{ $lane['label'] }}</h3><p>{{ $lane['note'] }}</p></div><span class="exp-sx-count">{{ count($lane['items']) }}</span></header>
            @foreach($lane['items'] as $item)
                <a class="exp-sx-ticket" href="{{ route('gef.platform.section', ['module'=>$activeModule,'section'=>$activeSection,'record'=>$item['code']]) }}#record-detail" aria-label="Preview {{ $item['code'] }}: {{ $item['title'] }}">
                    <small>{{ $item['code'] }} <span aria-hidden="true">↗</span></small>
                    <strong>{{ $item['title'] }}</strong>
                    <span>{{ $item['detail'] }}</span>
                    <footer><span aria-hidden="true">◉</span> {{ $item['owner'] }}</footer>
                </a>
            @endforeach
        </section>
    @endforeach
</div>
<p class="exp-sx-disclaimer">This board uses fictional requests. It does not read queues, change workflow states, contact users or record an approval.</p>
