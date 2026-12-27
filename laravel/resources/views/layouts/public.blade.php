<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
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
                <a href="/api/v1/overview">API</a>
            </nav>
        </div>
    </header>
    <main id="content" class="wrap">
        @yield('content')
    </main>
    <footer class="site-footer">
        <div class="wrap">
            <p>XR Radar is a portfolio catalog of public XR software. Maintenance signals come from GitHub metadata, not from running project code.</p>
            <p>License classification uses GitHub SPDX metadata and a pinned allowlist. Visibility is never used to infer a license.</p>
        </div>
    </footer>
    @stack('scripts')
</body>
</html>
