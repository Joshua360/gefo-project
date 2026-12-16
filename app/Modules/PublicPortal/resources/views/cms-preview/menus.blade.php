@extends('gef-demo-auth::layout')
@section('title', 'Navigation menus')
@section('content')
<section class="workspace-heading"><div><p class="eyebrow">F06 · WEBSITE STRUCTURE</p><h1>Navigation menus</h1><p class="muted">Review existing public navigation destinations.</p></div><button class="button primary" disabled>Add menu item · planned</button></section>
<div class="notice">Menu ordering and configuration will become editable during the CMS implementation phase.</div>
<section class="panel"><div class="panel-head"><h2>Public navigation destinations</h2><span class="pill neutral">Read-only</span></div><div class="table-wrap"><table><thead><tr><th>Position</th><th>Label</th><th>Destination</th><th>Action</th></tr></thead><tbody>@foreach ($navigation as $label=>$name)<tr><td>{{ $loop->iteration }}</td><td><strong>{{ $label }}</strong></td><td>{{ parse_url(route('gef.portal.'.$name), PHP_URL_PATH) }}</td><td><a class="text-link" href="{{ route('gef.portal.'.$name) }}">Open ↗</a></td></tr>@endforeach</tbody></table></div></section>
@endsection
