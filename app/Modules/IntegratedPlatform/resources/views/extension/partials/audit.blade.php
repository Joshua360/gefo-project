<ol class="s78-audit-list">@foreach($screenData['events'] as $event)
    <li><span class="s78-audit-time">{{ $event['when'] }}</span><span class="s78-audit-marker" aria-hidden="true"></span><div><span class="s78-overline">{{ $event['id'] }} · NOT A REAL EVENT</span><h3>{{ $event['type'] }}</h3><p>{{ $event['detail'] }}</p></div></li>
@endforeach</ol>
<div class="s78-audit-footer"><p>For the real Public portal & CMS editorial activity history (a separate system), use the existing CMS audit screen.</p>@if($isAdmin)<a class="s78-text-link" href="{{ url('/admin/cms-activity') }}">Open CMS activity history <span aria-hidden="true">↗</span></a>@endif</div>
