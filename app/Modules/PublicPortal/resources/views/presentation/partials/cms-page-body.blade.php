<section class="section card"><div class="prose rich-body">{{ \App\Modules\PublicPortal\Services\Cms\CmsBody::render($cmsPage->body,$cmsPage->body_format) }}</div></section>
@foreach($cmsPage->content_blocks ?? [] as $block)
    @php($data=$block['data'])
    @continue(!($data['visible'] ?? false))
    <section class="section card">
        <h2>{{ $data['heading'] }}</h2>
        @php($image = \App\Modules\PublicPortal\Services\Cms\PublishedMedia::url($data['media_asset_id'] ?? null) ?? \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::imageUrl($data['image_key'] ?? ''))
        @if($image)
            <img src="{{ $image }}" alt="{{ $data['image_alt'] }}" loading="lazy" style="width:100%;max-height:360px;object-fit:cover;border-radius:12px">
        @endif
        @if($block['type'] === 'text')
            <div class="prose rich-body">{{ \App\Modules\PublicPortal\Services\Cms\CmsBody::render($data['body'],'html') }}</div>
        @elseif(isset($data['body']))
            <p style="white-space:pre-wrap">{{ $data['body'] }}</p>
        @endif
        @if(isset($data['cta_target']) && ($target=\App\Modules\PublicPortal\Services\Cms\CmsBlockContent::targetUrl($data['cta_target'])))
            <a class="btn" href="{{ $target }}">{{ $data['cta_label'] }}</a>
        @endif
        @if($block['type'] === 'featured_projects')
            <div class="grid three">@forelse(array_slice($blockProjects ?? [],0,(int)$data['limit']) as $project) @include('gef-portal-preview::partials.project-card') @empty <p class="empty">No published project records available.</p> @endforelse</div>
        @endif
    </section>
@endforeach
