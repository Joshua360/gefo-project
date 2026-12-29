@if(!empty($cmsPage->body))
    <section class="section card"><div class="prose rich-body">{{ \App\Modules\PublicPortal\Services\Cms\CmsBody::render($cmsPage->body, $cmsPage->body_format) }}</div></section>
@endif
@foreach($cmsPage->content_blocks ?? [] as $block)
    @include('gef-portal-preview::partials.cms-block', ['block' => $block])
@endforeach
