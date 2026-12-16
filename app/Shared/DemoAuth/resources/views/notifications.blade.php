@extends('gef-demo-auth::layout')
@section('title', 'Notifications')
@section('content')
<section class="workspace-heading"><div><p class="eyebrow">F04 · BUSINESS PROCESSES</p><h1>Notifications</h1><p class="muted">A shared inbox for reviews, updates and reporting reminders.</p></div><span class="pill neutral">Preview only</span></section>
<div class="notice"><strong>Not actual notifications.</strong> The examples below illustrate the future F04 notification service. No inbox or read status is stored.</div>
<section class="panel"><div class="panel-head"><h2>Example inbox</h2></div><div class="activity-list">
@foreach ([['R','Review requested','An editorial revision is ready for review.','Approval example'],['P','Progress update available','A published update can be viewed from its project page.','Monitoring example'],['D','Reporting reminder','An upcoming reporting period will appear here.','Reminder example']] as $item)<article><span class="tile-icon">{{ $item[0] }}</span><div><h3>{{ $item[1] }}</h3><p>{{ $item[2] }}</p><small>{{ $item[3] }}</small></div><span class="pill neutral">Sample</span></article>@endforeach
</div></section>
@endsection
