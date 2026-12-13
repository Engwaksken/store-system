@extends('layouts.guest')
@section('title', 'Reset password')
@section('heading', 'Choose a new password')
@section('content')
<form method="POST" action="{{ route('password.update') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <div class="field"><label for="email">E-mail</label><input id="email" type="email" name="email" value="{{ old('email', $email) }}" required></div>
    <div class="field"><label for="password">New password</label><input id="password" type="password" name="password" required autocomplete="new-password"><div class="hint">At least 8 characters with letters and numbers.</div></div>
    <div class="field"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" type="password" name="password_confirmation" required></div>
    <button class="btn btn-block">Reset password</button>
</form>
@endsection
