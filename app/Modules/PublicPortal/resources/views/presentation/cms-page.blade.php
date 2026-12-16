@extends('gef-portal-preview::layout')
@section('title',$cmsPage->title)
@section('content')
@include('gef-portal-preview::partials.heading',['title'=>$cmsPage->title,'subtitle'=>$cmsPage->summary ?? ''])
@include('gef-portal-preview::partials.cms-page-body')
@if($pageSlug === 'contact')
<section class="card section"><h2>Contact information</h2>@include('gef-portal-preview::partials.cms-contacts')<p class="muted">Online enquiry submission is not enabled yet.</p></section>
@endif
@endsection
