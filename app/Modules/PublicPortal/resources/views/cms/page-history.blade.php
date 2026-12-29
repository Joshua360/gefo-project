<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Private page preview | GEF Kenya</title>
    <style>
        *{box-sizing:border-box} body{margin:0;background:#f4f7f5;color:#20382c;font:15px/1.65 system-ui,sans-serif} a{color:#005833;text-underline-offset:3px} header{background:#005833;color:#fff;padding:20px max(20px,calc((100% - 1100px)/2));} header a{color:#fff} header p{margin:4px 0 0} main{max-width:1140px;margin:auto;padding:28px 20px 48px} .links{display:flex;gap:18px;flex-wrap:wrap;margin-bottom:20px} .notice{background:#fff5dd;border:1px solid #e7c47b;padding:12px 16px;border-radius:8px;margin-bottom:20px} .layout{display:grid;grid-template-columns:minmax(0,2fr) minmax(260px,1fr);gap:22px;align-items:start} article,aside{background:#fff;border:1px solid #dbe5de;border-radius:12px;padding:24px;min-width:0} h1{font:700 32px/1.22 Georgia,serif;margin:14px 0;color:#005833;overflow-wrap:anywhere} h2{font-size:19px;margin:0 0 12px} .meta{font-size:13px;color:#526b5c;overflow-wrap:anywhere} .body,.summary{white-space:pre-wrap;overflow-wrap:anywhere} .rich-body{white-space:normal}.rich-body p{margin:0 0 1em}.rich-body h2,.rich-body h3{color:#005833;margin:1em 0 .5em}.rich-body blockquote{border-left:3px solid #005833;margin:1em 0;padding-left:1em}.summary{font-size:17px;font-weight:500} .body{border-top:1px solid #dbe5de;padding-top:18px;margin-top:18px} .revision{padding:12px 0;border-top:1px solid #dbe5de;overflow-wrap:anywhere} .revision a{font-weight:600} .active{border-left:3px solid #005833;padding-left:12px} .paging{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:12px} .tag{font-size:12px;font-weight:700;color:#005833} .quality{background:#fff;border:1px solid #dbe5de;padding:16px 20px;border-radius:10px;margin:18px 0}.quality h2{margin-bottom:4px}.quality p{margin:4px 0 10px}.quality ul{padding-left:22px;margin:8px 0}.quality li{margin:4px 0}.quality .blocked{color:#8e2b1a}.quality .warning{color:#865a00}.quality .good{color:#005833} .review-panel{margin:18px 0;padding:18px 20px;background:#fff;border:1px solid #dbe5de;border-radius:10px} .review-panel h2{margin:0 0 6px}.review-panel textarea{display:block;width:100%;max-width:650px;min-height:80px;padding:10px;border:1px solid #9ab5a2;border-radius:6px;margin:8px 0}.review-panel .actions{display:flex;gap:12px;flex-wrap:wrap}.review-panel button{background:#005833;color:#fff;border:0;border-radius:6px;padding:9px 15px;font:inherit;cursor:pointer}.review-panel .muted{background:#465b4d}.review-panel .meta{margin:5px 0 12px} @media(max-width:760px){.layout{grid-template-columns:1fr} article,aside{padding:18px} h1{font-size:27px}}
    </style>
<link rel="stylesheet" href="{{ asset('css/gef-admin/dashboard.css') }}?v=1">
    <script src="{{ asset('js/gef-brand/typeface-preview.js') }}?v=2"></script>
    <link rel="stylesheet" href="{{ asset('css/gef-brand/design-system-v2.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('css/gef-brand/design-polish-v3.css') }}?v=3">
    <link rel="icon" href="{{ \App\Shared\BrandAssets::favicon() }}">
</head>
<body class="gef-history">
<header><strong>GEF Kenya | Content administration</strong><p>Private saved revision preview</p></header>
<main>
    <nav class="links" aria-label="Administration links">
        <a href="{{ url('/admin/pages') }}">Back to website pages</a>
        <a href="{{ url('/admin/pages/'.$page->getKey().'/edit') }}">Edit latest draft</a>
        <a href="{{ route('gef.cms.pages.history', ['page' => $page->getKey()]) }}">View latest saved revision</a>
    </nav>
    <div class="notice"><strong>Private preview.</strong> This is a saved revision, not a live public page. Publication controls below are visible only to authorized CMS publishers.</div>
    <section class="quality" aria-label="Editorial readiness review">
        <h2>Editorial checklist &mdash; revision {{ $selected->revision_number }}</h2>
        <p class="{{ $review['ready'] ? 'good' : 'blocked' }}"><strong>{{ $review['label'] }}</strong>
            &middot; {{ $review['visible_sections'] }} visible section(s)
            &middot; {{ $review['is_latest'] ? 'Latest saved revision' : 'Historical revision' }}
            &middot; {{ $review['is_public'] ? 'Live revision' : 'Not live' }}
        </p>
        @if ($review['blockers'])
            <strong class="blocked">Fix before publishing:</strong>
            <ul class="blocked">@foreach ($review['blockers'] as $problem)<li>{{ $problem }}</li>@endforeach</ul>
        @else
            <p class="good">Automated content, section and media-reference checks passed.</p>
        @endif
        @if ($review['warnings'])
            <strong class="warning">Editorial reminders:</strong>
            <ul class="warning">@foreach ($review['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul>
        @endif
        <p class="meta">Before publication, manually confirm factual accuracy, image rights, link destinations,
            desktop/mobile layout and accessibility. These checks do not record editorial approval.</p>
    </section>
    @include('gef-cms::page-review-controls')
    @include('gef-cms-release::release-controls',['releaseRecord'=>$page,'releaseKind'=>'page'])
    <div class="layout">
        <article>
            <div class="meta">{{ $page->slug }} &middot; Revision {{ $selected->revision_number }} &middot; {{ $selected->created_at->format('d M Y H:i') }} &middot; {{ $selected->creator?->name ?? 'Unknown author' }}</div>
            @if ((string) $page->published_revision_id === (string) $selected->getKey())
                <p class="tag">Designated publication revision</p>
            @else
                <p class="tag">Not the designated publication revision</p>
            @endif
            <p><a href="{{ route('gef.cms.pages.full-preview', ['page' => $page->getKey(), 'revision' => $selected->revision_number]) }}" target="_blank" rel="noopener noreferrer">Open this revision in the full portal design</a></p>
            <h1>{{ $selected->title }}</h1>
            @if ($selected->summary)<div class="summary">{{ $selected->summary }}</div>@endif
            <div class="body {{ $selected->body_format === 'html' ? 'rich-body' : '' }}">@if ($selected->body_format === 'html'){{ \App\Modules\PublicPortal\Services\Cms\CmsBody::render($selected->body, $selected->body_format) }}@else{{ $selected->body }}@endif</div>
            @include('gef-cms::content-blocks', ['blocks' => $selected->content_blocks ?? []])
        </article>
        <aside>
            <h2>Revision history</h2>
            <p class="meta">{{ $revisions->total() }} saved revision(s), newest first.</p>
            @foreach ($revisions as $revision)
                <div class="revision {{ $selected->getKey() === $revision->getKey() ? 'active' : '' }}">
                    <a href="{{ route('gef.cms.pages.history', ['page' => $page->getKey(), 'revision' => $revision->revision_number]) }}" @if ($selected->getKey() === $revision->getKey()) aria-current="page" @endif>V{{ $revision->revision_number }} &middot; {{ $revision->title }}</a>
                    <div class="meta">{{ $revision->created_at->format('d M Y H:i') }} &middot; {{ $revision->creator?->name ?? 'Unknown author' }}</div>
                </div>
            @endforeach
            <nav class="paging" aria-label="Revision pagination">
                @if ($revisions->previousPageUrl())<a href="{{ $revisions->previousPageUrl() }}">Newer</a>@endif
                <span class="meta">Page {{ $revisions->currentPage() }} of {{ $revisions->lastPage() }}</span>
                @if ($revisions->nextPageUrl())<a href="{{ $revisions->nextPageUrl() }}">Older</a>@endif
            </nav>
        </aside>
    </div>
</main>
</body>
</html>
