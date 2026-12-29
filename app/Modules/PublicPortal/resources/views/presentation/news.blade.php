@extends('gef-portal-preview::layout')
@section('title',$cmsPage->title ?? 'News & media')
@section('content')
@if(isset($cmsPage) && ($cmsPage->template_key ?? null) === 'news_v1')
    @include('gef-portal-preview::partials.portal-page-sections')
@else
@include('gef-portal-preview::partials.heading',['title'=>'News & media','subtitle'=>'Browse programme updates, field stories and announcements. Local demonstration releases are not official publications.'])
<div class="grid three">@foreach($articles as $article) @include('gef-portal-preview::partials.article-card') @endforeach</div>
<section class="resource-band"><div><h2>Explore environmental imagery</h2><p>The gallery is prepared for approved photographs and other media from the shared document module.</p></div><a class="btn" href="{{ route('gef.portal.gallery') }}">Open gallery <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></section>
@endif
@endsection
