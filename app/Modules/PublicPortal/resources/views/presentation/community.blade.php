@extends('gef-portal-preview::layout')
@section('title',$cmsPage->title ?? 'Community')
@section('content')
@if(isset($cmsPage) && ($cmsPage->template_key ?? null) === 'community_v1')
    @include('gef-portal-preview::partials.portal-page-sections')
@else
@include('gef-portal-preview::partials.heading',['title'=>'Community','subtitle'=>'A future space for moderated discussions, feedback and participation in environmental initiatives.'])
<section class="split-feature community-hero"><div><p class="kicker">JOIN THE CONVERSATION</p><h2>Shared knowledge. Collective action.</h2><p>Authorised participants will be able to join discussions and respond to approved polls through the shared platform.</p><span class="pill neutral">Participation preview · not enabled</span></div><img src="{{ \App\Shared\BrandAssets::image('photo-climate-action') }}" alt="" loading="lazy" decoding="async"></section>
<div class="grid two section"><section class="card"><p class="kicker">DISCUSSIONS</p><h2>Discussion forum</h2><p>Example topics showing the planned community experience.</p><div class="topic-list">@foreach(['Environmental restoration and community engagement','Sharing lessons from project implementation','Accessing project information and reports'] as $topic)<div><h3>{{ $topic }}</h3><span class="muted small">Illustrative topic · posting not enabled</span></div>@endforeach</div></section><section class="card"><p class="kicker">PUBLIC PARTICIPATION</p><h2>Poll preview</h2><p>Which area of the portal would you explore first?</p><fieldset disabled><legend class="sr-only">Example poll options</legend>@foreach(['Project information','Environmental progress','Public reports','News and stories'] as $option)<label class="radio-option"><input type="radio" name="preview-poll">{{ $option }}</label>@endforeach<button class="btn" type="button">Vote (not enabled)</button></fieldset><p class="muted small">No votes or results are collected in this preview.</p></section></div>
@endif
@endsection
