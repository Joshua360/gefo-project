@extends('gef-integrated-platform::layout')

@section('page_title', 'Internal review workspace')

@section('content')
<div class="s09-review">
    <section class="s09-page-hero" aria-labelledby="internal-review-title">
        <div class="s09-review-hero-copy">
            <span class="s09-eyebrow">ADMINISTRATION / INTERNAL REVIEW</span>
            <h1 id="internal-review-title">Private project <em>review tools.</em></h1>
            <p>Unlisted project-owner links for presentation preparation, technical mapping and frontend acceptance. These are not included in the client-facing sidebar, homepage or screen finder.</p>
            <div class="s09-review-hero-actions"><a class="s09-cta s09-cta-light" href="{{ route('gef.platform.home') }}">Return to platform</a></div>
        </div>
    </section>
    <div class="platform-section-heading"><div><p class="platform-eyebrow">OWNER TOOLS</p><h2>Presentation and quality assurance</h2><p>Only authorised demonstration administrators can open these routes.</p></div></div>
    <div class="platform-screen-grid">
        <a class="platform-screen-card" href="{{ route('gef.platform.tour') }}"><h3>Presentation tour</h3><p>Guided cross-module demonstration walkthroughs.</p><span class="platform-screen-enter">Open guided tour →</span></a>
        <a class="platform-screen-card" href="{{ route('gef.platform.readiness') }}"><h3>All screens &amp; QA</h3><p>Searchable route directory, acceptance checklist and asset registration.</p><span class="platform-screen-enter">Open review directory →</span></a>
    </div>
    <div class="platform-section-heading"><div><p class="platform-eyebrow">PLATFORM PLANNING</p><h2>Technical overview and TOR tracking</h2><p>Planning material is not part of the client's day-to-day navigation.</p></div></div>
    <div class="platform-screen-grid">
        @foreach($module['sections'] as $slug => $screen)
            <a class="platform-screen-card" href="{{ route('gef.platform.section', ['module' => 'f00', 'section' => $slug]) }}">
                <h3>{{ $screen['label'] }}</h3><p>{{ $screen['description'] }}</p><span class="platform-screen-enter">Open internal screen →</span>
            </a>
        @endforeach
    </div>
</div>
@endsection
