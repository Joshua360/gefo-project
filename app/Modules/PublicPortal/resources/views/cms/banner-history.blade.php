<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Private banner preview | GEF Kenya</title>
    <style>
        *{box-sizing:border-box} body{margin:0;background:#f4f7f5;color:#20382c;font:15px/1.65 system-ui,sans-serif} a{color:#005833;text-underline-offset:3px} header{background:#005833;color:#fff;padding:20px max(20px,calc((100% - 1100px)/2));} header a{color:#fff} header p{margin:4px 0 0} main{max-width:1140px;margin:auto;padding:28px 20px 48px} .links{display:flex;gap:18px;flex-wrap:wrap;margin-bottom:20px} .notice{background:#fff5dd;border:1px solid #e7c47b;padding:12px 16px;border-radius:8px;margin-bottom:20px} .layout{display:grid;grid-template-columns:minmax(0,2fr) minmax(260px,1fr);gap:22px;align-items:start} article,aside{background:#fff;border:1px solid #dbe5de;border-radius:12px;padding:24px;min-width:0} h1{font:700 32px/1.22 Georgia,serif;margin:14px 0;color:#005833;overflow-wrap:anywhere} h2{font-size:19px;margin:0 0 12px} .meta{font-size:13px;color:#526b5c;overflow-wrap:anywhere} .body,.summary{white-space:pre-wrap;overflow-wrap:anywhere} .rich-body{white-space:normal}.rich-body p{margin:0 0 1em}.rich-body h2,.rich-body h3{color:#005833;margin:1em 0 .5em}.rich-body blockquote{border-left:3px solid #005833;margin:1em 0;padding-left:1em}.summary{font-size:17px;font-weight:500} .body{border-top:1px solid #dbe5de;padding-top:18px;margin-top:18px} .revision{padding:12px 0;border-top:1px solid #dbe5de;overflow-wrap:anywhere} .revision a{font-weight:600} .active{border-left:3px solid #005833;padding-left:12px} .paging{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:12px} .tag{font-size:12px;font-weight:700;color:#005833} @media(max-width:760px){.layout{grid-template-columns:1fr} article,aside{padding:18px} h1{font-size:27px}}
    </style>
<link rel="stylesheet" href="{{ asset('css/gef-admin/dashboard.css') }}?v=1">
<link rel="stylesheet" href="{{ asset('css/gef-admin/cms-editorial-review.css') }}?v=9">
    <script src="{{ asset('js/gef-brand/typeface-preview.js') }}?v=2"></script>
    <link rel="stylesheet" href="{{ asset('css/gef-brand/design-system-v2.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('css/gef-brand/design-polish-v3.css') }}?v=3">
    <link rel="icon" href="{{ \App\Shared\BrandAssets::favicon() }}">
</head>
<body class="gef-history">
<header><strong>GEF Kenya | Content administration</strong><p>Private saved revision preview</p></header>
<main>
    <nav class="links" aria-label="Administration links">
        <a href="{{ url('/admin/banners') }}">Back to homepage banners</a>
        <a href="{{ url('/admin/banners/'.$banner->getKey().'/edit') }}">Edit latest draft</a>
        <a href="{{ route('gef.cms.banners.history', ['banner' => $banner->getKey()]) }}">View latest saved revision</a>
    </nav>
    <div class="notice"><strong>Private preview.</strong> This is a saved revision, not a live public banner. Publication controls below are visible only to authorized CMS publishers.</div>
    @include('gef-cms-release::content-review-controls')
    @include('gef-cms-release::release-controls',['releaseRecord'=>$banner,'releaseKind'=>'banner'])
    <div class="layout">
        <article>
            <div class="meta">{{ $banner->slug }} &middot; Revision {{ $selected->revision_number }} &middot; {{ $selected->created_at->format('d M Y H:i') }} &middot; {{ $selected->creator?->name ?? 'Unknown author' }}</div>
            @if ((string) $banner->published_revision_id === (string) $selected->getKey())
                <p class="tag">Designated publication revision</p>
            @else
                <p class="tag">Not the designated publication revision</p>
            @endif
            <h1>{{ $selected->title }}</h1>
            @if ($selected->summary)<div class="summary">{{ $selected->summary }}</div>@endif
            <div class="body">
                <p class="meta">Draft display order: {{ $selected->sort_order }} &middot; {{ $selected->enabled ? 'Included when published' : 'Hidden when published' }}</p>
                @php($image = $selected->media_asset_id ? route('gef.cms.media.preview', ['asset' => $selected->media_asset_id]) : \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::imageUrl($selected->image_key))
                @if ($image)
                    <img src="{{ $image }}" alt="{{ $selected->image_alt }}" style="width:100%;max-height:340px;object-fit:cover;border-radius:8px">
                @endif
                @if ($selected->cta_target && ($target = \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::targetUrl($selected->cta_target)))
                    <p><a href="{{ $target }}">{{ $selected->cta_label }}</a></p>
                @endif
            </div>
        </article>
        <aside>
            <h2>Revision history</h2>
            <p class="meta">{{ $revisions->total() }} saved revision(s), newest first.</p>
            @foreach ($revisions as $revision)
                <div class="revision {{ $selected->getKey() === $revision->getKey() ? 'active' : '' }}">
                    <a href="{{ route('gef.cms.banners.history', ['banner' => $banner->getKey(), 'revision' => $revision->revision_number]) }}" @if ($selected->getKey() === $revision->getKey()) aria-current="page" @endif>V{{ $revision->revision_number }} &middot; {{ $revision->title }}</a>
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
