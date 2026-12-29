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
    @php
        $viewer = auth()->user();
        $showAdminNav = $viewer instanceof \App\Models\User
            && $viewer->canAccessPanel(\Filament\Facades\Filament::getPanel('admin'));
        $directoryOpen = request()->routeIs('directory') || request()->routeIs('project') || request()->routeIs('accounts') || request()->routeIs('account') || request()->routeIs('contribute');
    @endphp
    <header class="site-header">
        <div class="wrap header-row">
            <a class="brand" href="{{ route('overview') }}">
                <span class="brand-mark" aria-hidden="true"></span>
                XR Radar
            </a>
            <button type="button" class="nav-toggle" data-nav-toggle aria-expanded="false" aria-controls="primary-nav">Menu</button>
            <nav id="primary-nav" aria-label="Primary" data-primary-nav>
                <div class="nav-primary">
                    <a class="nav-link" href="{{ route('overview') }}" @if(request()->routeIs('overview')) aria-current="page" @endif>
                        @include('public.partials.lucide-icon', ['name' => 'layout-dashboard'])
                        Overview
                    </a>
                    <div class="nav-dropdown" data-nav-dropdown>
                        <button
                            type="button"
                            class="nav-dropdown-toggle"
                            data-nav-dropdown-toggle
                            aria-expanded="false"
                            aria-haspopup="true"
                            aria-controls="directory-menu"
                            @if($directoryOpen) aria-current="true" @endif
                        >
                            @include('public.partials.lucide-icon', ['name' => 'compass'])
                            Directory
                            @include('public.partials.lucide-icon', ['name' => 'chevron-down', 'class' => 'nav-chevron'])
                        </button>
                        <div class="nav-dropdown-menu" id="directory-menu" data-nav-dropdown-menu hidden>
                            <a href="{{ route('directory') }}" @if(request()->routeIs('directory') || request()->routeIs('project')) aria-current="page" @endif>
                                @include('public.partials.lucide-icon', ['name' => 'folder-git-2'])
                                Projects
                            </a>
                            <a href="{{ route('accounts') }}" @if(request()->routeIs('accounts') || request()->routeIs('account')) aria-current="page" @endif>
                                @include('public.partials.lucide-icon', ['name' => 'users-round'])
                                Accounts
                            </a>
                            <a href="{{ route('contribute') }}" @if(request()->routeIs('contribute')) aria-current="page" @endif>
                                @include('public.partials.lucide-icon', ['name' => 'hand-helping'])
                                Contribute
                            </a>
                        </div>
                    </div>
                    <a class="nav-link" href="{{ route('emerging') }}" @if(request()->routeIs('emerging')) aria-current="page" @endif>
                        @include('public.partials.lucide-icon', ['name' => 'trending-up'])
                        Emerging
                    </a>
                    <a class="nav-link" href="{{ route('aggregations') }}" @if(request()->routeIs('aggregations')) aria-current="page" @endif>
                        @include('public.partials.lucide-icon', ['name' => 'chart-no-axes-combined'])
                        Analytics
                    </a>
                    <a class="nav-link" href="{{ route('library') }}" @if(request()->routeIs('library') || request()->routeIs('feed')) aria-current="page" @endif>
                        @include('public.partials.lucide-icon', ['name' => 'library'])
                        Library
                    </a>
                </div>
                <div class="nav-utility">
                    <a class="nav-icon" href="{{ route('get-started') }}" @if(request()->routeIs('get-started')) aria-current="page" @endif aria-label="Get started" title="Get started">
                        @include('public.partials.lucide-icon', ['name' => 'circle-help'])
                        <span class="nav-icon-label">Get started</span>
                    </a>
                    @if($showAdminNav)
                        <a class="nav-icon" href="/admin" aria-label="Admin" title="Admin">
                            @include('public.partials.lucide-icon', ['name' => 'shield-check'])
                            <span class="nav-icon-label">Admin</span>
                        </a>
                    @endif
                    <button type="button" class="theme-toggle" data-theme-toggle aria-pressed="false" aria-label="Dark mode">
                        <svg class="theme-icon theme-icon-moon" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M16.8 14.2A7.2 7.2 0 0 1 9.8 4.4 7.4 7.4 0 1 0 19.6 14a7.1 7.1 0 0 1-2.8.2z"></path>
                        </svg>
                        <svg class="theme-icon theme-icon-sun" viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="12" cy="12" r="3.6"></circle>
                            <path d="M12 2.6v2.1M12 19.3v2.1M2.6 12h2.1M19.3 12h2.1M5.2 5.2l1.5 1.5M17.3 17.3l1.5 1.5M18.8 5.2l-1.5 1.5M6.7 17.3l-1.5 1.5"></path>
                        </svg>
                    </button>
                </div>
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
    @unless(request()->routeIs('compare'))
        @include('public.partials.compare-drawer')
    @endunless
    @stack('scripts')
</body>
</html>
