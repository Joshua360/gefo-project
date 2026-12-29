@php
    $data = $block['data'] ?? [];
    $type = $block['type'] ?? '';
@endphp
@if($data['visible'] ?? false)
    @if($type === 'home_hero')
        @php
            $uploaded = !empty($cmsPreview) && !empty($data['media_asset_id'])
                ? route('gef.cms.media.preview', ['asset' => $data['media_asset_id']])
                : \App\Modules\PublicPortal\Services\Cms\PublishedMedia::url($data['media_asset_id'] ?? null);
            $image = $uploaded ?? \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::imageUrl($data['image_key']);
        @endphp
        <section class="hero gef-home-hero">
            <div class="hero-copy">
                <p class="kicker light"><span class="accent-rule"></span> {{ $data['eyebrow'] }}</p>
                <h1>{{ $data['heading'] }}<br>{{ $data['heading_line'] }} <em>{{ $data['heading_highlight'] }}</em></h1>
                <p>{{ $data['body'] }}</p>
                <div class="actions">
                    @if($target = \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::targetUrl($data['cta_target']))
                        <a class="btn gold" href="{{ $target }}">{{ $data['cta_label'] }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    @endif
                    @if(!empty($data['secondary_label']) && ($secondaryTarget = \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::targetUrl($data['secondary_target'] ?? '')))
                        <a class="btn outline" href="{{ $secondaryTarget }}">{{ $data['secondary_label'] }}</a>
                    @endif
                </div>
                @if(!empty($data['note']))<div class="hero-note">{{ $data['note'] }}</div>@endif
            </div>
            <div class="hero-art">
                @if($image)<img src="{{ $image }}" alt="{{ \App\Modules\PublicPortal\Services\Cms\EditorialMediaMetadata::publicAlt($data['image_alt'] ?? null) }}" fetchpriority="high" decoding="async">@endif
                <span class="hero-art-note">{{ $uploaded ? 'EDITORIAL PHOTOGRAPH' : 'ILLUSTRATIVE IMAGE' }}</span>
            </div>
        </section>
    @elseif($type === 'home_stats')
        <section class="stats-section" aria-label="{{ $data['heading'] }}">
            <div class="stats-intro"><span class="kicker">{{ $data['eyebrow'] }}</span><h2>{{ $data['heading'] }}</h2><span class="muted small">{{ $data['note'] }}</span></div>
            <div class="stats-grid">
                <div class="stat"><span>{{ $data['projects_label'] }}</span><strong>{{ $summary->projectCount }}</strong><small>Project catalogue</small></div>
                <div class="stat"><span>{{ $data['cycles_label'] }}</span><strong>{{ $summary->representedCycleCount }}</strong><small>Sample records</small></div>
                <div class="stat"><span>{{ $data['grant_label'] }}</span><strong class="money">@include('gef-portal-preview::partials.money', ['amount' => $summary->gefGrantUsd])</strong><small>Demonstration total</small></div>
                <div class="stat"><span>{{ $data['cofinance_label'] }}</span><strong class="money">@include('gef-portal-preview::partials.money', ['amount' => $summary->coFinancingUsd])</strong><small>Demonstration total</small></div>
            </div>
        </section>
    @elseif($type === 'home_focus_areas')
        <section class="section">
            <div class="section-head"><div><p class="kicker">{{ $data['eyebrow'] }}</p><h2>{{ $data['heading'] }}</h2><p>{{ $data['body'] }}</p></div><a class="text-link" href="{{ route('gef.portal.projects.index') }}">{{ $data['link_label'] }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
            <div class="focal-grid">
                @foreach([['Biodiversity','forest','01','photo-stories'],['Climate Change','climate','02','photo-solar'],['International Waters','waters','03','photo-water'],['Land Degradation','land','04','photo-land'],['Chemicals & Waste','circular','05','circular']] as $area)
                    <a class="focal-card gef-photo-focal focal-{{ $area[1] }}" href="{{ route('gef.portal.projects.index', ['focal' => $area[0]]) }}">
                        <img class="gef-focal-image" src="{{ \App\Shared\BrandAssets::image($area[3]) }}" alt="" loading="lazy" decoding="async">
                        <span class="focal-index">{{ $area[2] }}</span><span class="focal-name">{{ $area[0] }}</span><span class="focal-arrow" aria-hidden="true"><i class="fa-solid fa-arrow-right"></i></span>
                    </a>
                @endforeach
            </div>
        </section>
    @elseif($type === 'home_projects')
        <section class="section">
            <div class="section-head"><div><p class="kicker">{{ $data['eyebrow'] }}</p><h2>{{ $data['heading'] }}</h2><p>{{ $data['body'] }}</p></div><a class="btn subtle" href="{{ route('gef.portal.projects.index') }}">{{ $data['link_label'] }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
            <div class="grid three">@forelse(array_slice($blockProjects ?? [], 0, (int) $data['limit']) as $project) @include('gef-portal-preview::partials.project-card') @empty <p class="empty">No project records available.</p> @endforelse</div>
        </section>
    @elseif($type === 'home_cycles')
        @php
            $uploaded = !empty($cmsPreview) && !empty($data['media_asset_id'])
                ? route('gef.cms.media.preview', ['asset' => $data['media_asset_id']])
                : \App\Modules\PublicPortal\Services\Cms\PublishedMedia::url($data['media_asset_id'] ?? null);
            $image = $uploaded ?? \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::imageUrl($data['image_key']);
        @endphp
        <section class="cycle-banner gef-photo-cycle">
            @if($image)<img class="gef-cycle-image" src="{{ $image }}" alt="{{ \App\Modules\PublicPortal\Services\Cms\EditorialMediaMetadata::publicAlt($data['image_alt'] ?? null) }}" loading="lazy" decoding="async">@endif
            <div><p class="kicker light">{{ $data['eyebrow'] }}</p><h2>{{ $data['heading'] }}</h2><p>{{ $data['body'] }}</p></div>
            <a class="btn gold" href="{{ route('gef.portal.cycles.index') }}">{{ $data['cta_label'] }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
        </section>
    @elseif($type === 'home_news')
        <section class="section">
            <div class="section-head"><div><p class="kicker">{{ $data['eyebrow'] }}</p><h2>{{ $data['heading'] }}</h2><p>{{ $data['body'] }}</p></div><a class="text-link" href="{{ route('gef.portal.news.index') }}">{{ $data['link_label'] }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
            <div class="grid three">@forelse(array_slice($blockArticles ?? [], 0, (int) $data['limit']) as $article) @include('gef-portal-preview::partials.article-card') @empty <p class="empty">No news available.</p> @endforelse</div>
        </section>
    @elseif($type === 'home_resources')
        <section class="resource-band"><div><p class="kicker">{{ $data['eyebrow'] }}</p><h2>{{ $data['heading'] }}</h2><p>{{ $data['body'] }}</p></div><div class="actions"><a class="btn" href="{{ route('gef.portal.documents') }}">{{ $data['primary_label'] }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a><a class="btn subtle" href="{{ route('gef.portal.help') }}">{{ $data['secondary_label'] }}</a></div></section>
    @else
        @include('gef-portal-preview::partials.cms-block', ['block' => $block])
    @endif
@endif
