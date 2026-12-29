@extends('gef-portal-preview::layout')
@section('title',$cmsPage->title ?? 'Documents')
@section('content')
@if(isset($cmsPage) && ($cmsPage->template_key ?? null) === 'documents_v1')
    @include('gef-portal-preview::partials.portal-page-sections')
@else
@include('gef-portal-preview::partials.heading',['title'=>'Document repository','subtitle'=>'Discover public report metadata and portfolio resources in one place.'])
<div class="resource-band compact"><div><p class="kicker">PUBLIC INFORMATION</p><h2>Reports and resources</h2><p>Sample document records only. Approved files and authorised downloads will be supplied by the shared EDMS service.</p></div><span class="pill neutral">{{ count($documents) }} sample {{ count($documents) === 1 ? 'record' : 'records' }}</span></div>
<form class="card search-form" method="get" action="{{ route('gef.portal.documents') }}"><label>Search documents<input type="search" name="q" value="{{ $q }}" maxlength="120" placeholder="Search title or category"></label><button class="btn" type="submit">Search <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button><a class="text-link" href="{{ route('gef.portal.documents') }}">Clear</a></form>
@include('gef-portal-preview::partials.document-list')
@endif
@endsection
