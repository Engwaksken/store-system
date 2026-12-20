@extends('layouts.guest')
@section('title', 'Two-step sign-in')
@section('heading', 'Two-step sign-in')
@section('content')
<p class="muted">Open your authenticator app and enter the 6-digit code for this system. Lost your phone? Enter one of your recovery codes instead.</p>
<form method="POST" action="{{ route('two-factor.verify') }}">
    @csrf
    <div class="field"><label for="code">Code</label><input id="code" type="text" name="code" required autofocus autocomplete="one-time-code" inputmode="text" maxlength="20" placeholder="123456"></div>
    <button class="btn btn-block">Continue</button>
    <p><a class="auth-back" href="{{ route('login') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to sign in</a></p>
</form>
@endsection
