@extends('gef-portal-preview::layout')
@section('title','Sitemap')
@section('content')
@include('gef-portal-preview::partials.heading',['title'=>'Sitemap','subtitle'=>'Find every major public portal section in one place.'])
<div class="grid three sitemap-grid">@foreach($navigation as $label=>$name)<a class="card sitemap-card" href="{{ route('gef.portal.'.$name) }}"><span class="number-icon">{{ str_pad((string)$loop->iteration,2,'0',STR_PAD_LEFT) }}</span><strong>{{ $label }}</strong><span aria-hidden="true"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></a>@endforeach</div>
@if(!empty($publishedPages))<section class="section"><h2>Published editorial pages</h2><div class="grid three">@foreach($publishedPages as $slug=>$revision) @continue(in_array($slug,['home','about','contact','help'],true))<a class="card sitemap-card" href="{{ route('gef.portal.pages.show',$slug) }}"><strong>{{ $revision->title }}</strong><span aria-hidden="true"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></a>@endforeach</div></section>@endif
@endsection
