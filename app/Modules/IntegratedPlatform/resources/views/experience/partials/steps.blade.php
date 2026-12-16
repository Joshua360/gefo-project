<div class="exp-process-layout">
    @foreach($screenData['steps'] as $step)
        <div class="exp-process-step"><span class="exp-process-number">{{ sprintf('%02d', $loop->iteration) }}</span><div><span class="exp-mini-tag">{{ $step['state'] }}</span><h3>{{ $step['title'] }}</h3><p>{{ $step['detail'] }}</p></div></div>
    @endforeach
</div>
<div class="exp-process-footer"><span aria-hidden="true">◎</span><div><strong>No workflow is being executed.</strong><p>This presentation documents the proposed journey. Role checks, state transitions, notifications and audit logging will be connected later.</p></div></div>
