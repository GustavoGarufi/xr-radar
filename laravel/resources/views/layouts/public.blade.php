<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>
        (function () {
            try {
                var stored = localStorage.getItem('xr-radar-theme');
                var theme = stored === 'dark' || stored === 'light' ? stored : 'light';
                document.documentElement.setAttribute('data-theme', theme);
            } catch (error) {
                document.documentElement.setAttribute('data-theme', 'light');
            }
        })();
    </script>
    <title>@yield('title', 'XR Radar')</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=fraunces:500,600|source-sans-3:400,500,600,700" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a class="skip" href="#content">Skip to content</a>
    @if(config('radar.demo_mode'))
        <div class="demo-banner" role="status">Demo data from synthetic fixtures. Not live GitHub observations.</div>
    @endif
    <header class="site-header">
        <div class="wrap header-row">
            <a class="brand" href="{{ route('overview') }}">
                <span class="brand-mark" aria-hidden="true"></span>
                XR Radar
            </a>
            <nav aria-label="Primary">
                <a href="{{ route('overview') }}" @if(request()->routeIs('overview')) aria-current="page" @endif>Overview</a>
                <a href="{{ route('directory') }}" @if(request()->routeIs('directory')) aria-current="page" @endif>Directory</a>
                <a href="{{ route('accounts') }}" @if(request()->routeIs('accounts') || request()->routeIs('account')) aria-current="page" @endif>Accounts</a>
                <a href="{{ route('emerging') }}" @if(request()->routeIs('emerging')) aria-current="page" @endif>Emerging</a>
                <a href="{{ route('aggregations') }}" @if(request()->routeIs('aggregations')) aria-current="page" @endif>Aggregations</a>
                <a href="{{ route('compare') }}" @if(request()->routeIs('compare')) aria-current="page" @endif>Compare</a>
                <a href="{{ route('library') }}" @if(request()->routeIs('library')) aria-current="page" @endif>Library</a>
                <a href="{{ route('feed') }}" @if(request()->routeIs('feed')) aria-current="page" @endif>Feed</a>
                <a href="{{ route('get-started') }}" @if(request()->routeIs('get-started')) aria-current="page" @endif>Get started</a>
                <a href="/admin">Admin</a>
                <button type="button" class="theme-toggle" data-theme-toggle aria-pressed="false" aria-label="Dark mode">
                    <svg class="theme-icon theme-icon-moon" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M16.8 14.2A7.2 7.2 0 0 1 9.8 4.4 7.4 7.4 0 1 0 19.6 14a7.1 7.1 0 0 1-2.8.2z"></path>
                    </svg>
                    <svg class="theme-icon theme-icon-sun" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="12" r="3.6"></circle>
                        <path d="M12 2.6v2.1M12 19.3v2.1M2.6 12h2.1M19.3 12h2.1M5.2 5.2l1.5 1.5M17.3 17.3l1.5 1.5M18.8 5.2l-1.5 1.5M6.7 17.3l-1.5 1.5"></path>
                    </svg>
                </button>
            </nav>
        </div>
    </header>
    <main id="content" class="wrap">
        @yield('content')
    </main>
    <footer class="site-footer">
        <div class="wrap">
            <p>XR Radar is a public catalog of XR software. Maintenance signals come from GitHub metadata, not from running project code.</p>
            <p>License classification uses GitHub SPDX metadata and a pinned allowlist. Visibility is never used to infer a license.</p>
        </div>
    </footer>
    @stack('scripts')
</body>
</html>
