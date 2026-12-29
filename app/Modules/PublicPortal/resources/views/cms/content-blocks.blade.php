@if (count($blocks))
    <div style="margin-top:24px;border-top:1px solid #dbe5de;padding-top:18px">
        <h2>Visual content sections</h2>
        @foreach ($blocks as $block)
            @php($data = $block['data'])
            <section style="padding:16px;margin:12px 0;background:#f4f7f5;border:1px solid #dbe5de;border-radius:8px;overflow-wrap:anywhere">
                <p class="meta">{{ str_replace('_', ' ', ucfirst($block['type'])) }} &middot; {{ $data['visible'] ? 'Included in this draft' : 'Hidden in this draft' }}</p>
                @if ($data['visible'])
                    <h2>{{ $data['heading'] }}</h2>
                    @php($image = !empty($data['media_asset_id']) ? route('gef.cms.media.preview', ['asset' => $data['media_asset_id']]) : \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::imageUrl($data['image_key'] ?? ''))
                    @if ($image)
                        <img src="{{ $image }}" alt="{{ \App\Modules\PublicPortal\Services\Cms\EditorialMediaMetadata::publicAlt($data['image_alt'] ?? null) }}" style="width:100%;max-height:260px;object-fit:cover;border-radius:6px">
                    @endif
                    @if ($block['type'] === 'text')
                        <div class="rich-body">{{ \App\Modules\PublicPortal\Services\Cms\CmsBody::render($data['body'], 'html') }}</div>
                    @elseif (isset($data['body']))
                        <p style="white-space:pre-wrap">{{ $data['body'] }}</p>
                    @endif
                    @if (isset($data['cta_target']) && ($target = \App\Modules\PublicPortal\Services\Cms\CmsBlockContent::targetUrl($data['cta_target'])))
                        <a href="{{ $target }}">{{ $data['cta_label'] }}</a>
                    @endif
                    @if ($block['type'] === 'featured_projects')
                        <p>Placeholder: up to {{ $data['limit'] }} published projects from F01. Live cards will be connected in Phase 4G.</p>
                    @endif
                @endif
            </section>
        @endforeach
    </div>
@endif
