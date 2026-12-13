@extends('layouts.guest')
@section('title', 'Forgot password')
@section('heading', 'Forgot password')
@section('content')
<p class="muted">Enter your account e-mail and we will send a reset link.</p>
<form method="POST" action="{{ route('password.email') }}">
    @csrf
    <div class="field"><label for="email">E-mail</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus></div>
    <button class="btn btn-block">Send reset link</button>
    <p><a class="auth-back" href="{{ route('login') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to sign in</a></p>
</form>
@endsection
