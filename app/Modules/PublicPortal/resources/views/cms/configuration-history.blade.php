<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Private configuration preview | GEF Kenya</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f4;color:#20382c;font:15px/1.6 system-ui,sans-serif}header{background:#005833;color:white;padding:20px max(20px,calc((100% - 1120px)/2))}main{max-width:1160px;margin:auto;padding:24px 20px 48px}a{color:#005833;text-underline-offset:3px}nav{display:flex;gap:20px;flex-wrap:wrap;margin-bottom:20px}.notice{background:#fff5dd;border:1px solid #e7c47b;padding:14px 16px;border-radius:8px;margin-bottom:20px}.layout{display:grid;grid-template-columns:minmax(0,2fr) minmax(260px,1fr);gap:24px;align-items:start}article,aside{background:white;border:1px solid #dbe5de;border-radius:12px;padding:24px;overflow-wrap:anywhere;min-width:0}h1{font:700 30px/1.2 Georgia,serif;color:#005833;margin:8px 0 12px}h2{font-size:18px;margin:0 0 12px}.meta{color:#51665a;font-size:13px}.links{display:flex;flex-wrap:wrap;gap:10px;padding:16px;background:#eaf2ec;border-radius:8px}.links span{background:white;padding:8px 12px;border-radius:6px;font-weight:600}.row{border-top:1px solid #dbe5de;padding:12px 0}.row p{margin:4px 0;white-space:pre-wrap}.current{border-left:3px solid #005833;padding-left:12px}.paging{display:flex;justify-content:space-between;margin-top:16px}@media(max-width:760px){.layout{grid-template-columns:1fr}}
</style><link rel="stylesheet" href="{{ asset('css/gef-admin/dashboard.css') }}?v=1">
<link rel="stylesheet" href="{{ asset('css/gef-admin/cms-editorial-review.css') }}?v=9">
    <script src="{{ asset('js/gef-brand/typeface-preview.js') }}?v=2"></script>
    <link rel="stylesheet" href="{{ asset('css/gef-brand/design-system-v2.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('css/gef-brand/design-polish-v3.css') }}?v=3">
    <link rel="icon" href="{{ \App\Shared\BrandAssets::favicon() }}">
</head><body class="gef-history">
@php($spec = \App\Modules\PublicPortal\Services\Cms\CmsSiteConfiguration::class)
@php($historyRoute = 'gef.cms.'.$slug.'.history')
<header><strong>GEF Kenya | Content administration</strong><div>Private saved configuration</div></header>
<main><nav><a href="{{ url('/admin/'.$slug) }}">Back to management</a><a href="{{ url('/admin/'.$slug.'/'.$record->getKey().'/edit') }}">Edit latest draft</a><a href="{{ route($historyRoute,[$kind=>$record->getKey()]) }}">Latest revision</a></nav>
<div class="notice"><strong>Private preview.</strong> Saved configuration is not live. Publication controls below are visible only to authorized CMS publishers. External destinations are shown as text only.</div>
@include('gef-cms-release::content-review-controls')
    @include('gef-cms-release::release-controls',['releaseRecord'=>$record,'releaseKind'=>$kind])
<div class="layout"><article>
<div class="meta">Revision {{ $selected->revision_number }} &middot; {{ $selected->created_at->format('d M Y H:i') }} &middot; {{ $selected->creator?->name ?? 'Unknown author' }}</div>
<h1>{{ $kind==='menu' ? ($spec::LOCATIONS[$record->location] ?? $record->location) : 'Website settings' }}</h1>
<p class="meta">{{ (string)$record->published_revision_id === (string)$selected->getKey() ? 'Designated publication revision' : 'Not the designated publication revision' }}</p>
@if($kind==='menu')
<h2>Enabled link order</h2><div class="links">@forelse(array_filter($selected->content['items'] ?? [],fn($item)=>$item['enabled']) as $item)<span>{{ $item['label'] }}</span>@empty<span>No enabled links</span>@endforelse</div>
<h2 style="margin-top:20px">All saved links</h2>
@forelse($selected->content['items'] ?? [] as $item)<div class="row"><strong>{{ $loop->iteration }}. {{ $item['label'] }}</strong><p>{{ $item['target']==='external' ? $item['external_url'] : ($spec::TARGETS[$item['target']] ?? 'Unknown destination') }}</p><div class="meta">{{ $item['enabled'] ? 'Included when published' : 'Hidden when published' }} &middot; {{ $item['new_tab'] ? 'New tab' : 'Same tab' }}</div></div>@empty<p>No links saved.</p>@endforelse
@else
@foreach($spec::SETTING_LABELS as $field=>$label)<div class="row"><strong>{{ $label }}</strong><p>{{ $selected->content[$field] ?? 'Not configured' }}</p></div>@endforeach
<h2 style="margin-top:20px">Social links</h2>@foreach($spec::SOCIALS as $key=>$label)<div class="row"><strong>{{ $label }}</strong><p>{{ $selected->content['social_'.$key] ?? 'Not configured' }}</p></div>@endforeach
@endif
</article><aside><h2>Revision history</h2><p class="meta">{{ $revisions->total() }} saved revision(s)</p>@foreach($revisions as $revision)<div class="row {{ $selected->getKey()===$revision->getKey()?'current':'' }}"><a href="{{ route($historyRoute,[$kind=>$record->getKey(),'revision'=>$revision->revision_number]) }}">Version {{ $revision->revision_number }}</a><div class="meta">{{ $revision->created_at->format('d M Y H:i') }} &middot; {{ $revision->creator?->name ?? 'Unknown author' }}</div></div>@endforeach
<div class="paging">@if($revisions->previousPageUrl())<a href="{{ $revisions->previousPageUrl() }}">Previous</a>@endif @if($revisions->nextPageUrl())<a href="{{ $revisions->nextPageUrl() }}">Next</a>@endif</div></aside></div></main></body></html>
