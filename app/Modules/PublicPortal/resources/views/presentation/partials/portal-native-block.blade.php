@php
    $type = $block['type'] ?? '';
    $data = $block['data'] ?? [];
@endphp
@if($data['visible'] ?? false)
    @if($type === 'portal_intro')
        @php
            $uploaded = !empty($cmsPreview) && !empty($data['media_asset_id'])
                ? route('gef.cms.media.preview', ['asset' => $data['media_asset_id']])
                : \App\Modules\PublicPortal\Services\Cms\PublishedMedia::url($data['media_asset_id'] ?? null);
            $image = $uploaded ?? \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::imageUrl($data['image_key'] ?? '');
        @endphp
        <section class="split-feature gef-cms-inner-intro"><div><p class="kicker">{{ $data['eyebrow'] }}</p><h2>{{ $data['heading'] }}</h2><p>{{ $data['body'] }}</p>
        @if(!empty($data['cta_label']) && ($target = \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::targetUrl($data['cta_target'] ?? '')))
            <a class="btn" href="{{ $target }}">{{ $data['cta_label'] }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
        @endif</div>@if($image)<img src="{{ $image }}" alt="{{ \App\Modules\PublicPortal\Services\Cms\EditorialMediaMetadata::publicAlt($data['image_alt'] ?? null) }}" loading="lazy" decoding="async">@endif</section>
    @elseif($type === 'portal_feature_cards')
        <section class="section"><div class="section-head"><div><p class="kicker">{{ $data['eyebrow'] }}</p><h2>{{ $data['heading'] }}</h2></div></div>
        <div class="grid three">@foreach(range(1,3) as $number)<article class="card feature"><span class="number-icon">{{ sprintf('%02d', $number) }}</span><h3>{{ $data['card'.$number.'_title'] }}</h3><p>{{ $data['card'.$number.'_body'] }}</p></article>@endforeach</div></section>
    @elseif($type === 'portal_notice')
        <section class="resource-band"><div><h2>{{ $data['heading'] }}</h2><p>{{ $data['body'] }}</p></div>
        @if(!empty($data['cta_label']) && ($target = \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::targetUrl($data['cta_target'] ?? '')))
            <a class="btn" href="{{ $target }}">{{ $data['cta_label'] }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
        @elseif(!empty($data['badge']))<span class="pill neutral">{{ $data['badge'] }}</span>@endif</section>
    @elseif($type === 'portal_cycles_grid')
        <section class="section gef-cms-dynamic-section"><h2 class="gef-cms-dynamic-title">{{ $data['heading'] }}</h2>
        <div class="grid four">@foreach($cycles as $cycle)<a class="card cycle-card" href="{{ route('gef.portal.cycles.show',$cycle) }}"><div class="cycle-top"><span class="kicker">FUNDING CYCLE</span><span class="cycle-index">{{ $loop->iteration < 10 ? '0'.$loop->iteration : $loop->iteration }}</span></div><strong>{{ $cycle }}</strong><span class="cycle-count">{{ $counts[$cycle] ?? 0 }} sample {{ ($counts[$cycle] ?? 0) === 1 ? 'project' : 'projects' }}</span><span class="text-link card-link">Browse cycle <span aria-hidden="true"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></span></a>@endforeach</div>
</section>
    @elseif($type === 'portal_project_directory')
        <section class="section gef-cms-dynamic-section"><div class="section-head"><div><h2>{{ $data['heading'] }}</h2><p>{{ $data['body'] }}</p></div></div>
        <div class="directory-layout"><aside class="filter-panel"><div class="filter-title"><h2>Filter projects</h2><a class="text-link small" href="{{ $fixedCycle ? route('gef.portal.cycles.show',$fixedCycle) : route('gef.portal.projects.index') }}">Clear all</a></div><form class="filter" method="get" action="{{ $fixedCycle ? route('gef.portal.cycles.show',$fixedCycle) : route('gef.portal.projects.index') }}">
<label>Project name or GEF ID<input type="search" name="q" value="{{ $q }}" maxlength="120" placeholder="Search projects"></label>
@if(!$fixedCycle)<label>Cycle<select name="cycle"><option value="">All cycles</option>@foreach($cycles as $option)<option value="{{ $option }}" @selected($cycle === $option)>{{ $option }}</option>@endforeach</select></label>@endif
@foreach(['focal'=>['Focal area',$focals,$focal], 'agency'=>['Agency',$agencies,$agency], 'status'=>['Implementation status',$statuses,$status]] as $field=>$spec)<label>{{ $spec[0] }}<select name="{{ $field }}"><option value="">All</option>@if($spec[2] !== '' && !in_array($spec[2],$spec[1],true))<option value="{{ $spec[2] }}" selected>{{ $spec[2] }}</option>@endif @foreach($spec[1] as $option)<option value="{{ $option }}" @selected($spec[2] === $option)>{{ $option }}</option>@endforeach</select></label>@endforeach
<button class="btn" type="submit">Apply filters <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button></form><div class="filter-note">Only sample data is available. CSV export will be connected after approval of the data contract.</div></aside>
<section class="directory-results" aria-label="Project search results"><div class="results-heading"><div><span class="kicker">PROJECT CATALOGUE</span><h2>{{ count($projects) }} matching {{ count($projects) === 1 ? 'project' : 'projects' }}</h2></div><a class="text-link" href="{{ route('gef.portal.cycles.index') }}">Browse cycles <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div><div class="grid directory-cards">@forelse($projects as $project) @include('gef-portal-preview::partials.project-card') @empty <div class="empty"><h3>No matching sample projects</h3><p>Try clearing the filters or searching for a different project name.</p><a class="btn subtle" href="{{ $fixedCycle ? route('gef.portal.cycles.show',$fixedCycle) : route('gef.portal.projects.index') }}">Clear filters</a></div> @endforelse</div></section></div>
</section>
    @elseif($type === 'portal_news_grid')
        <section class="section gef-cms-dynamic-section"><h2 class="gef-cms-dynamic-title">{{ $data['heading'] }}</h2>
        <div class="grid three">@foreach($articles as $article) @include('gef-portal-preview::partials.article-card') @endforeach</div>
</section>
    @elseif($type === 'portal_gallery')
        <section class="section gef-cms-dynamic-section"><h2>{{ $data['heading'] }}</h2><p class="callout"><strong>Illustrative gallery:</strong> {{ $data['body'] }}</p>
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
</section>
    @elseif($type === 'portal_document_directory')
        <section class="section gef-cms-dynamic-section"><h2 class="gef-cms-dynamic-title">{{ $data['heading'] }}</h2>
        <form class="card search-form" method="get" action="{{ route('gef.portal.documents') }}"><label>Search documents<input type="search" name="q" value="{{ $q }}" maxlength="120" placeholder="Search title or category"></label><button class="btn" type="submit">Search <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button><a class="text-link" href="{{ route('gef.portal.documents') }}">Clear</a></form>
@include('gef-portal-preview::partials.document-list')
</section>
    @elseif($type === 'portal_community_preview')
        <div class="grid two section"><section class="card"><p class="kicker">DISCUSSIONS</p><h2>{{ $data['heading'] }}</h2><p>{{ $data['body'] }}</p><div class="topic-list">@foreach(['Environmental restoration and community engagement','Sharing lessons from project implementation','Accessing project information and reports'] as $topic)<div><h3>{{ $topic }}</h3><span class="muted small">Illustrative topic · posting not enabled</span></div>@endforeach</div></section><section class="card"><p class="kicker">PUBLIC PARTICIPATION</p><h2>{{ $data['secondary_heading'] }}</h2><p>{{ $data['secondary_body'] }}</p><fieldset disabled><legend class="sr-only">Example poll options</legend>@foreach(['Project information','Environmental progress','Public reports','News and stories'] as $option)<label class="radio-option"><input type="radio" name="preview-poll">{{ $option }}</label>@endforeach<button class="btn" type="button">Vote (not enabled)</button></fieldset><p class="muted small">No votes or results are collected in this preview.</p></section></div>

    @elseif($type === 'portal_contact_details')
        <section class="card contact-info gef-cms-contact-panel"><p class="kicker light">GET IN TOUCH</p><h2>{{ $data['heading'] }}</h2><p>{{ $data['body'] }}</p>
            <div class="contact-detail"><span>General enquiries</span><strong>{{ $siteSettings['contact_email'] ?? 'Official email pending' }}</strong></div>
            <div class="contact-detail"><span>Office information</span><strong>{{ $siteSettings['contact_address'] ?? 'Official address pending' }}</strong></div>
            @if(!empty($siteSettings['contact_phone']))<div class="contact-detail"><span>Telephone</span><strong>{{ $siteSettings['contact_phone'] }}</strong></div>@endif
            <div class="contact-detail"><span>Portal support</span><a href="{{ route('gef.portal.help') }}">Visit Help &amp; FAQs <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
        </section>
    @elseif($type === 'portal_enquiry_preview')
        <section class="card gef-cms-contact-panel"><p class="kicker">PUBLIC ENQUIRIES</p><h2>{{ $data['heading'] }}</h2><p class="muted">{{ $data['body'] }}</p>
            <fieldset disabled><label>Your name<input type="text" placeholder="Full name"></label><label>Email<input type="email" placeholder="name@example.org"></label><label>Subject<select><option>General enquiry</option></select></label><label>Message<textarea rows="4" placeholder="How can we help?"></textarea></label><button class="btn" type="button">Send enquiry (not enabled)</button></fieldset>
        </section>
    @else
        @include('gef-portal-preview::partials.cms-block', ['block' => $block])
    @endif
@endif
