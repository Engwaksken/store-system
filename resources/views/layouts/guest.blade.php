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
    @include('partials.skyline')
    <main class="auth-main">
        <div class="auth-panel">
            <div class="brand">
                @if($logoPath)
                    <img src="{{ asset('storage/'.$logoPath) }}" alt="{{ $companyName }}" class="auth-logo">
                @else
                    <i class="fas fa-helmet-safety brand-icon" aria-hidden="true"></i>
                    <span>
                        <strong>{{ $companyName }}</strong>
                        <small>{{ $appSubtitle }}</small>
                    </span>
                @endif
            </div>
            <h1>@yield('heading', 'Welcome back')</h1>
            @include('partials.flash')
            @yield('content')
        </div>
    </main>
</div>
</body>
</html>
