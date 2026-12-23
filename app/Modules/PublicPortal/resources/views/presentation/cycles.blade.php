@extends('gef-portal-preview::layout')
@section('title','Project cycles')
@section('content')
@include('gef-portal-preview::partials.heading',['title'=>'Project cycles','subtitle'=>'Browse the GEF funding cycles. Counts reflect only the available sample records.'])
<div class="grid four">@foreach($cycles as $cycle)<a class="card cycle-card" href="{{ route('gef.portal.cycles.show',$cycle->code) }}"><div class="cycle-top"><span class="kicker">FUNDING CYCLE</span><span class="cycle-index">{{ $loop->iteration < 10 ? '0'.$loop->iteration : $loop->iteration }}</span></div><strong>{{ $cycle->name }}</strong><span class="cycle-count">{{ $counts[$cycle->code] ?? 0 }} sample {{ ($counts[$cycle->code] ?? 0) === 1 ? 'project' : 'projects' }}</span><span class="text-link card-link">Browse cycle <span aria-hidden="true"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></span></a>@endforeach</div>
<section class="resource-band"><div><h2>Prefer to search across cycles?</h2><p>Filter by project name, focal area, implementing agency or status.</p></div><a class="btn" href="{{ route('gef.portal.projects.index') }}">All projects <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></section>
@endsection
