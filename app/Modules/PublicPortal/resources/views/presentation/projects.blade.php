@extends('gef-portal-preview::layout')
@section('title',$cmsPage->title ?? ($fixedCycle ?? 'All projects'))
@section('content')
@if(isset($cmsPage) && ($cmsPage->template_key ?? null) === 'projects_v1')
    @include('gef-portal-preview::partials.portal-page-sections')
@else
@include('gef-portal-preview::partials.heading',['title'=>$fixedCycle ? $fixedCycle.' projects' : 'All projects','subtitle'=>'Explore the demonstration project catalogue. Search by GEF ID or project title, or narrow your results with filters.'])
<div class="directory-layout"><aside class="filter-panel"><div class="filter-title"><h2>Filter projects</h2><a class="text-link small" href="{{ $fixedCycle ? route('gef.portal.cycles.show',$fixedCycle) : route('gef.portal.projects.index') }}">Clear all</a></div><form class="filter" method="get" action="{{ $fixedCycle ? route('gef.portal.cycles.show',$fixedCycle) : route('gef.portal.projects.index') }}">
<label>Project name or GEF ID<input type="search" name="q" value="{{ $q }}" maxlength="120" placeholder="Search projects"></label>
@if(!$fixedCycle)<label>Cycle<select name="cycle"><option value="">All cycles</option>@foreach($cycles as $option)<option value="{{ $option }}" @selected($cycle === $option)>{{ $option }}</option>@endforeach</select></label>@endif
@foreach(['focal'=>['Focal area',$focals,$focal], 'agency'=>['Agency',$agencies,$agency], 'status'=>['Implementation status',$statuses,$status]] as $field=>$spec)<label>{{ $spec[0] }}<select name="{{ $field }}"><option value="">All</option>@if($spec[2] !== '' && !in_array($spec[2],$spec[1],true))<option value="{{ $spec[2] }}" selected>{{ $spec[2] }}</option>@endif @foreach($spec[1] as $option)<option value="{{ $option }}" @selected($spec[2] === $option)>{{ $option }}</option>@endforeach</select></label>@endforeach
<button class="btn" type="submit">Apply filters <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button></form><div class="filter-note">Only sample data is available. CSV export will be connected after approval of the data contract.</div></aside>
<section class="directory-results" aria-label="Project search results"><div class="results-heading"><div><span class="kicker">PROJECT CATALOGUE</span><h2>{{ count($projects) }} matching {{ count($projects) === 1 ? 'project' : 'projects' }}</h2></div><a class="text-link" href="{{ route('gef.portal.cycles.index') }}">Browse cycles <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div><div class="grid directory-cards">@forelse($projects as $project) @include('gef-portal-preview::partials.project-card') @empty <div class="empty"><h3>No matching sample projects</h3><p>Try clearing the filters or searching for a different project name.</p><a class="btn subtle" href="{{ $fixedCycle ? route('gef.portal.cycles.show',$fixedCycle) : route('gef.portal.projects.index') }}">Clear filters</a></div> @endforelse</div></section></div>
@endif
@endsection
