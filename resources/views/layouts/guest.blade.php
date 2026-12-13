<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Sign in') · {{ $companyName }}</title>
    @include('partials.head-assets')
</head>
<body>
<div class="auth">
    <div class="auth-brand">
        <div class="brand">@if($logoPath)<img src="{{ asset('storage/'.$logoPath) }}" alt="" class="auth-logo">@else<i class="fas fa-helmet-safety brand-icon" aria-hidden="true"></i>@endif<strong>{{ $companyName }}</strong><small>{{ $appSubtitle }}</small></div>
        <p class="auth-tagline">Materials, stores and project costs in one place.</p>
    </div>
    <main class="auth-main"><div class="auth-panel">
        <h1>@yield('heading', 'Welcome back')</h1>
        @include('partials.flash')
        @yield('content')
    </div></main>
</div>
</body>
</html>
