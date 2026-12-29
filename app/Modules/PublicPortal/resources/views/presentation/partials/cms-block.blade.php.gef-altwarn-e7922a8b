@php
    $data = $block['data'] ?? [];
    $type = $block['type'] ?? '';
    $uploaded = !empty($cmsPreview) && !empty($data['media_asset_id'])
        ? route('gef.cms.media.preview', ['asset' => $data['media_asset_id']])
        : \App\Modules\PublicPortal\Services\Cms\PublishedMedia::url($data['media_asset_id'] ?? null);
    $image = $uploaded ?? \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::imageUrl($data['image_key'] ?? '');
@endphp
@if($data['visible'] ?? false)
    @if($type === 'hero')
        <section class="hero gef-cms-added-hero">
            <div class="hero-copy"><p class="kicker light">GEF KENYA</p><h2>{{ $data['heading'] }}</h2><p>{{ $data['body'] }}</p>
                @if($target = \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::targetUrl($data['cta_target']))<div class="actions"><a class="btn gold" href="{{ $target }}">{{ $data['cta_label'] }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>@endif
            </div>
            <div class="hero-art">@if($image)<img src="{{ $image }}" alt="{{ \App\Modules\PublicPortal\Services\Cms\EditorialMediaMetadata::publicAlt($data['image_alt'] ?? null) }}" loading="lazy">@endif</div>
        </section>
    @elseif($type === 'text')
        <section class="section gef-cms-content"><div class="section-head"><h2>{{ $data['heading'] }}</h2></div><div class="prose rich-body">{{ \App\Modules\PublicPortal\Services\Cms\CmsBody::render($data['body'], 'html') }}</div></section>
    @elseif($type === 'image_text')
        <section class="section gef-cms-split"><div class="gef-cms-media">@if($image)<img src="{{ $image }}" alt="{{ \App\Modules\PublicPortal\Services\Cms\EditorialMediaMetadata::publicAlt($data['image_alt'] ?? null) }}" loading="lazy" decoding="async">@endif</div><div class="gef-cms-split-copy"><h2>{{ $data['heading'] }}</h2><p>{{ $data['body'] }}</p></div></section>
    @elseif($type === 'featured_projects')
        <section class="section"><div class="section-head"><h2>{{ $data['heading'] }}</h2></div><div class="grid three">@forelse(array_slice($blockProjects ?? [], 0, (int) $data['limit']) as $project) @include('gef-portal-preview::partials.project-card') @empty <p class="empty">No project records available.</p> @endforelse</div></section>
    @elseif($type === 'cta')
        <section class="resource-band gef-cms-cta"><div><p class="kicker">GEF KENYA</p><h2>{{ $data['heading'] }}</h2><p>{{ $data['body'] }}</p></div>@if($target = \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::targetUrl($data['cta_target']))<a class="btn" href="{{ $target }}">{{ $data['cta_label'] }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>@endif</section>
    @elseif($type === 'youtube' && ($embed = \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::youtubeEmbedUrl($data['youtube_url'])))
        <section class="section gef-cms-video"><h2>{{ $data['heading'] }}</h2><div class="gef-cms-video-frame"><iframe src="{{ $embed }}" title="{{ $data['heading'] }}" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allow="accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe></div></section>
    @elseif($type === 'hero_text')
        <section class="section gef-cms-text-hero" aria-label="{{ $data['heading'] }}">
            <div class="gef-cms-text-hero-content">
                @if(!empty($data['eyebrow']))<p class="kicker light">{{ $data['eyebrow'] }}</p>@endif
                <h2>{{ $data['heading'] }}</h2>
                <p class="gef-cms-text-hero-lead">{{ $data['body'] }}</p>
                @if(!empty($data['cta_label']) && ($target = \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::targetUrl($data['cta_target'] ?? '')))
                    <a class="btn gold" href="{{ $target }}">{{ $data['cta_label'] }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                @endif
            </div>
        </section>
    @elseif($type === 'image')
        <section class="section gef-cms-image-section" aria-label="{{ $data['heading'] }}">
            <h2>{{ $data['heading'] }}</h2>
            <figure class="gef-cms-image-figure">
                @if($image)<img src="{{ $image }}" alt="{{ \App\Modules\PublicPortal\Services\Cms\EditorialMediaMetadata::publicAlt($data['image_alt'] ?? null) }}" loading="lazy" decoding="async">@endif
                @if(!empty($data['caption']) || !empty($data['credit']))
                    <figcaption>
                        @if(!empty($data['caption']))<span>{{ $data['caption'] }}</span>@endif
                        @if(!empty($data['credit']))<small>Image credit: {{ $data['credit'] }}</small>@endif
                    </figcaption>
                @endif
            </figure>
        </section>
    @elseif($type === 'quote')
        <section class="section gef-cms-quote-section" aria-label="{{ $data['heading'] }}">
            <p class="kicker">{{ $data['heading'] }}</p>
            <blockquote>
                <p>{{ $data['quote'] }}</p>
                @if(!empty($data['attribution']))<footer>— {{ $data['attribution'] }}</footer>@endif
            </blockquote>
        </section>
    @elseif($type === 'text_columns')
        <section class="section gef-cms-columns-section" aria-label="{{ $data['heading'] }}">
            <h2>{{ $data['heading'] }}</h2>
            <div class="gef-cms-two-columns">
                <article><h3>{{ $data['left_heading'] }}</h3><p>{{ $data['left_body'] }}</p></article>
                <article><h3>{{ $data['right_heading'] }}</h3><p>{{ $data['right_body'] }}</p></article>
            </div>
        </section>
    @elseif($type === 'feature_grid')
        <section class="section gef-cms-features-section" aria-label="{{ $data['heading'] }}">
            <h2>{{ $data['heading'] }}</h2>
            <div class="gef-cms-feature-grid">
                @foreach(range(1, 3) as $number)
                    <article class="card gef-cms-feature-card"><span class="gef-cms-feature-index">{{ sprintf('%02d', $number) }}</span>
                        <h3>{{ $data['card'.$number.'_title'] }}</h3><p>{{ $data['card'.$number.'_body'] }}</p>
                    </article>
                @endforeach
            </div>
        </section>
    @elseif($type === 'social_links')
        <section class="section gef-cms-social"><h2>{{ $data['heading'] }}</h2><div class="gef-cms-social-links">
            @foreach(\App\Modules\PublicPortal\Services\Cms\CmsSiteConfiguration::SOCIALS as $network => $label)
                @if(\App\Modules\PublicPortal\Services\Cms\CmsSiteConfiguration::httpsUrl($siteSettings['social_'.$network] ?? null))
                    <a href="{{ $siteSettings['social_'.$network] }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $label }}"><i class="fa-brands fa-{{ ['facebook'=>'facebook-f', 'x'=>'x-twitter', 'linkedin'=>'linkedin-in', 'youtube'=>'youtube', 'instagram'=>'instagram'][$network] }}" aria-hidden="true"></i><span>{{ $label }}</span></a>
                @endif
            @endforeach
        </div></section>
    @endif
@endif
