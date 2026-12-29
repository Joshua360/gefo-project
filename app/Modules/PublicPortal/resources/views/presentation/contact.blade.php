@extends('gef-portal-preview::layout')
@section('title',$cmsPage->title ?? 'Contact')
@section('content')
@if(isset($cmsPage) && ($cmsPage->template_key ?? null) === 'contact_v1')
    @include('gef-portal-preview::partials.portal-page-sections')
@else
@include('gef-portal-preview::partials.heading',['title'=>'Contact','subtitle'=>'Find contact information and the planned route for public enquiries.'])
<div class="grid two contact-grid"><section class="card contact-info"><p class="kicker light">GET IN TOUCH</p><h2>We’re here to help.</h2><p>Official contact details and the enquiry routing process are awaiting stakeholder approval.</p><div class="contact-detail"><span>General enquiries</span><strong>{{ $siteSettings['contact_email'] ?? 'Official email pending' }}</strong></div><div class="contact-detail"><span>Office information</span><strong>{{ $siteSettings['contact_address'] ?? 'Official address pending' }}</strong></div>@if(!empty($siteSettings['contact_phone']))<div class="contact-detail"><span>Telephone</span><strong>{{ $siteSettings['contact_phone'] }}</strong></div>@endif<div class="contact-detail"><span>Portal support</span><a href="{{ route('gef.portal.help') }}">Visit Help &amp; FAQs <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div></section><section class="card"><p class="kicker">PUBLIC ENQUIRIES</p><h2>Send an enquiry</h2><p class="muted">Form preview only. No messages or personal information are submitted or stored.</p><fieldset disabled><label>Your name<input type="text" placeholder="Full name"></label><label>Email<input type="email" placeholder="name@example.org"></label><label>Subject<select><option>General enquiry</option></select></label><label>Message<textarea rows="4" placeholder="How can we help?"></textarea></label><button class="btn" type="button">Send enquiry (not enabled)</button></fieldset></section></div>
@endif
@endsection
