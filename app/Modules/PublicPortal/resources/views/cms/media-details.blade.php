@php
    $format = match($asset->mime_type) {
        'image/jpeg' => 'JPEG', 'image/png' => 'PNG', 'image/webp' => 'WebP', default => $asset->mime_type,
    };
    $reviewed = app(\App\Modules\PublicPortal\Services\Cms\EditorialMediaMetadata::class)->isReady($asset);
@endphp
<div style="display:grid;gap:1.1rem">
    <div style="background:rgba(100,116,139,.08);border-radius:12px;padding:12px;text-align:center">
        <img src="{{ route('gef.cms.media.preview', ['asset'=>$asset->getKey()]) }}"
             alt="{{ $details['alt_text'] }}"
             style="display:block;width:100%;max-height:410px;object-fit:contain;border-radius:7px" />
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px">
        <div><strong>Title</strong><p>{{ $details['title'] }}</p></div>
        <div><strong>Review status</strong><p>{{ $reviewed ? 'Reviewed' : 'Needs description review' }}</p></div>
        <div><strong>Dimensions</strong><p>{{ $asset->width }} × {{ $asset->height }} pixels</p></div>
        <div><strong>Format</strong><p>{{ $format }}</p></div>
        <div><strong>File size</strong><p>{{ number_format($asset->size_bytes / 1024, 1) }} KiB</p></div>
        <div><strong>Uploaded</strong><p>{{ $asset->created_at?->format('j M Y, H:i') ?? 'Unknown' }}</p></div>
        <div><strong>Uploaded by</strong><p>{{ $asset->uploader?->email ?? 'Unknown' }}</p></div>
        <div><strong>Library status</strong><p>{{ $asset->isTrashed() ? 'In Trash (restorable)' : 'Available' }}</p></div>
    </div>
    <div>
        <strong>Alternative text</strong>
        <p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $details['alt_text'] }}</p>
    </div>
    @if(filled($details['credit']))
        <div><strong>Photographer / credit</strong><p>{{ $details['credit'] }}</p></div>
    @endif
    <p style="font-size:.8rem;opacity:.7">Media ID: #{{ $asset->getKey() }}. Metadata changes are tracked under More → Details history.</p>
</div>
