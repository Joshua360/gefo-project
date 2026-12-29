@extends('gef-portal-preview::layout')
@section('title',$cmsPage->title ?? 'Gallery')
@section('content')
@if(isset($cmsPage) && ($cmsPage->template_key ?? null) === 'gallery_v1')
    @include('gef-portal-preview::partials.portal-page-sections')
@else
@include('gef-portal-preview::partials.heading',['title'=>'Media gallery','subtitle'=>'Explore illustrative environmental imagery across the platform’s focus areas.'])
<p class="callout"><strong>Illustrative gallery:</strong> these images are for visual context; they do not document verified GEF projects or events.</p>
<div class="grid three gallery-grid">
    @foreach([
        ['Biodiversity and landscapes','photo-stories'], ['Climate action','photo-climate-action'],
        ['Water management','photo-water'], ['Land restoration','photo-land'],
        ['Chemicals & waste','circular'], ['Environmental knowledge','photo-knowledge'],
        ['Renewable energy','photo-solar'], ['Sustainable development','photo-sustainability'],
        ['Climate awareness','photo-climate-action-2'], ['Portfolio resources','photo-portfolio'],
    ] as [$title,$key])
        <figure class="card gallery-card">
            <button type="button" class="gallery-open" data-gallery-image="{{ \App\Shared\BrandAssets::image($key) }}" data-gallery-title="{{ $title }}" aria-label="Enlarge {{ $title }} image">
                <img src="{{ \App\Shared\BrandAssets::image($key) }}" alt="Illustrative image: {{ $title }}" loading="lazy" decoding="async"><span aria-hidden="true"><i class="fa-solid fa-expand"></i></span>
            </button>
            <figcaption><p class="kicker">ILLUSTRATIVE IMAGE</p><h3>{{ $title }}</h3><p>For environmental context, not project evidence.</p></figcaption>
        </figure>
    @endforeach
</div>
<dialog id="gallery-dialog" class="gallery-dialog" aria-labelledby="gallery-caption"><div class="dialog-top"><strong id="gallery-caption">Image</strong><button type="button" class="btn subtle" data-gallery-close>Close ×</button></div><img id="gallery-image" alt=""><p>Illustrative image, not project evidence.</p></dialog>
@endif
@endsection
