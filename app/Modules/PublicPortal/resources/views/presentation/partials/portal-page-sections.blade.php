@if(!empty($cmsPreview))
    <div class="gef-cms-preview-notice" role="status">PRIVATE DRAFT PREVIEW · This page revision is not the public version.</div>
@endif
@include('gef-portal-preview::partials.heading', ['title' => $cmsPage->title, 'subtitle' => $cmsPage->summary ?? ''])
@if(!empty($cmsPage->body) && trim(strip_tags($cmsPage->body)) !== '')
    <section class="section card gef-cms-legacy-intro"><div class="prose rich-body">{{ \App\Modules\PublicPortal\Services\Cms\CmsBody::render($cmsPage->body, $cmsPage->body_format) }}</div></section>
@endif
<div class="gef-cms-page-sections {{ ($cmsPage->template_key ?? '') === 'contact_v1' ? 'gef-cms-page-contact' : '' }}">
@foreach($cmsPage->content_blocks ?? [] as $block)
    @include('gef-portal-preview::partials.portal-native-block', ['block' => $block])
@endforeach
</div>
