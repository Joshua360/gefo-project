@if($record)
    <div class="s78-dossier" id="user-detail"><div class="s78-dossier-top"><span class="s78-tag">{{ $record['code'] }} / SYNTHETIC PROFILE</span><a href="{{ route('gef.platform.section',['module'=>'f07','section'=>'users']) }}">Close example ×</a></div><h3>{{ $record['title'] }}</h3><dl>@foreach($record['facts'] as $fact)<div><dt>{{ $fact[0] }}</dt><dd>{{ $fact[1] }}</dd></div>@endforeach</dl></div>
@elseif(request()->has('record'))
    <div class="s78-inline-warning" role="status">That demo record was not found. Select a sample account from the directory below.</div>
@endif
<div class="s78-search-row"><label class="s78-search-label" for="s78-user-query">Find a sample user<input type="search" id="s78-user-query" placeholder="Search names, teams or roles…" autocomplete="off" data-s78-user-search></label><label class="s78-select-label" for="s78-user-status">Example status<select id="s78-user-status" data-s78-user-status><option value="all">All statuses</option><option value="enabled">Enabled</option><option value="pending">Invitation pending</option><option value="suspended">Suspended (example)</option></select></label></div>
<div class="s78-table-wrap"><table class="s78-table" aria-label="Fictional user directory"><thead><tr><th>Example account</th><th>Unit</th><th>Proposed role</th><th>Status</th><th>Inspect</th></tr></thead><tbody>
    @foreach($screenData['rows'] as $row)
        <tr data-s78-user-row data-s78-status="{{ str_contains(strtolower($row['status']),'pending') ? 'pending' : (str_contains(strtolower($row['status']),'suspended') ? 'suspended' : 'enabled') }}"><td><strong>{{ $row['name'] }}</strong><small>{{ $row['code'] }}</small></td><td>{{ $row['team'] }}</td><td>{{ $row['role'] }}</td><td><span class="s78-status">{{ $row['status'] }}</span></td><td><a href="{{ route('gef.platform.section',['module'=>'f07','section'=>'users','record'=>$row['code']]) }}">View dossier ↗</a></td></tr>
    @endforeach
</tbody></table></div>
<p class="s78-table-hint" data-s78-count aria-live="polite">Showing 6 synthetic user records</p>
