@extends('gef-demo-auth::layout')
@section('title', 'Sign in')
@section('content')
<div class="login-grid">
    <section class="intro-panel" aria-labelledby="intro-title">
        <div class="intro-copy">
            <p class="eyebrow pale">ONE INTEGRATED GEF PLATFORM</p>
            <h1 id="intro-title">Working together for a sustainable future.</h1>
            <p>Access your shared workspace for project information, documents, monitoring and publishing.</p>
        </div>
        <div class="intro-note"><span class="status-dot"></span> Shared platform identity · Development preview</div>
        <div class="login-art" aria-hidden="true"></div>
    </section>
    <section class="form-panel" aria-labelledby="login-title">
        <p class="eyebrow">MEMBERS PORTAL</p>
        <h2 id="login-title">Welcome back</h2>
        <p class="muted">Sign in with your authorised GEF account.</p>
        <form method="post" action="{{ route('gef.auth.authenticate') }}" class="login-form">
            @csrf
            <div class="field">
                <label for="email">Email address</label>
                <input type="email" name="email" id="email" value="{{ old('email') }}" autocomplete="username" required maxlength="255" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                @error('email')<p class="error" id="email-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input type="password" name="password" id="password" autocomplete="current-password" required maxlength="255" @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                <button class="password-toggle" type="button" data-password-toggle aria-controls="password" aria-pressed="false">Show password</button>
                @error('password')<p class="error" id="password-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <button class="button primary full" type="submit">Sign in <span aria-hidden="true">&rarr;</span></button>
        </form>
        <p class="muted small">Accounts are created by the authorised administrator. For access, contact your project team.</p>
    </section>
</div>
@endsection
