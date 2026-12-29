@extends('layouts.public')
@section('title', 'XR Radar — Library')
@section('content')
    <section class="hero compact">
        <h1>Library</h1>
        <p class="lede">Starred projects, watched projects, followed accounts, saved searches, and the local feed stay in this browser. Clearing site data deletes this local library.</p>
    </section>

    <nav class="range project-tabs" aria-label="Library sections">
        <a href="{{ route('library', ['tab' => 'starred']) }}" @if(($tab ?? 'starred') === 'starred') aria-current="page" @endif>
            @include('public.partials.lucide-icon', ['name' => 'star'])
            Starred projects
        </a>
        <a href="{{ route('library', ['tab' => 'watched']) }}" @if(($tab ?? '') === 'watched') aria-current="page" @endif>
            @include('public.partials.lucide-icon', ['name' => 'eye'])
            Watched projects
        </a>
        <a href="{{ route('library', ['tab' => 'followed']) }}" @if(($tab ?? '') === 'followed') aria-current="page" @endif>
            @include('public.partials.lucide-icon', ['name' => 'users-round'])
            Followed accounts
        </a>
        <a href="{{ route('library', ['tab' => 'searches']) }}" @if(($tab ?? '') === 'searches') aria-current="page" @endif>
            @include('public.partials.lucide-icon', ['name' => 'search'])
            Saved searches
        </a>
        <a href="{{ route('library', ['tab' => 'feed']) }}" @if(($tab ?? '') === 'feed') aria-current="page" @endif>
            @include('public.partials.lucide-icon', ['name' => 'rss'])
            Feed
        </a>
        <a href="{{ route('library', ['tab' => 'contribute']) }}" @if(($tab ?? '') === 'contribute') aria-current="page" @endif>
            @include('public.partials.lucide-icon', ['name' => 'bookmark'])
            Contribute
        </a>
    </nav>

    @if(($tab ?? 'starred') === 'starred')
    <section class="panel" data-library-root>
        <div class="surface-head">
            <h2>Starred projects</h2>
            @include('public.partials.info-tip', [
                'label' => 'About starred projects',
                'text' => 'Star marks a project you want to remember. The list is stored in this browser and is not a GitHub star. Hidden, private, and unrecognized-license projects disappear from this library.',
            ])
        </div>
        <div data-library-starred>
            <p class="empty">No starred projects in this browser yet.</p>
        </div>
    </section>
    @endif

    @if(($tab ?? '') === 'watched')
    <section class="panel" data-library-root>
        <div class="surface-head">
            <h2>Watched projects</h2>
            @include('public.partials.info-tip', [
                'label' => 'About watched projects',
                'text' => 'Watch marks a project you want to keep an eye on. The Feed tab uses this browser’s watches. Hidden, private, and unrecognized-license projects disappear from this library. Clearing site data deletes the local library.',
            ])
        </div>
        <div data-library-watched>
            <p class="empty">No watched projects in this browser yet.</p>
        </div>
    </section>
    @endif

    @if(($tab ?? '') === 'followed')
    <section class="panel" data-library-root>
        <div class="surface-head">
            <h2>Followed accounts</h2>
            @include('public.partials.info-tip', [
                'label' => 'About followed accounts',
                'text' => 'Follow is keyed by a durable account ID, not a login string. Follow is unavailable until an account ID exists. GitHub login is not required.',
            ])
        </div>
        <div data-library-followed>
            <p class="empty">No followed accounts in this browser yet.</p>
        </div>
    </section>
    @endif

    @if(($tab ?? '') === 'searches')
    <section class="panel" data-library-root>
        <div class="surface-head">
            <h2>Saved searches</h2>
            @include('public.partials.info-tip', [
                'label' => 'About saved searches',
                'text' => 'A saved search stores the current Directory filters from the URL. Opening it restores those filters. Clearing site data deletes saved searches with the rest of the local library.',
            ])
        </div>
        <div data-library-searches>
            <p class="empty">No saved searches in this browser yet.</p>
        </div>
    </section>
    @endif

    @if(($tab ?? '') === 'contribute')
    <section class="panel" data-contribute-library>
        <div class="surface-head">
            <h2>Contribution bookmarks and tracker</h2>
            @include('public.partials.info-tip', [
                'label' => 'About contribution bookmarks',
                'text' => 'Bookmarks and tracker statuses stay in this browser. They do not claim issues, comment, fork, or open pull requests on GitHub.',
            ])
        </div>
        <div data-contribute-bookmarks>
            <p class="empty">No contribution bookmarks in this browser yet.</p>
        </div>
    </section>
    @endif

    @if(($tab ?? '') === 'feed')
    <section class="panel" data-feed-root>
        <div class="surface-head">
            <h2>Feed</h2>
            @include('public.partials.info-tip', [
                'label' => 'About the local feed',
                'text' => 'The feed uses this browser’s watches and follows plus stored catalog events: first seen, observations, releases, issues, and pull requests. Hidden projects disappear. Duplicate collection replays do not duplicate feed items. There is no public API of personal feeds. Clearing site data deletes the watches and follows that drive this feed.',
            ])
        </div>
        <p class="lede">Recent catalog events for projects you watch and creators you follow in this browser. The window is the last {{ $windowDays }} days. This page does not call GitHub.</p>
        <p class="hint">Empty until this browser has watches or follows. Events link to catalog pages and show freshness.</p>
        <div data-feed-list>
            <p class="empty">Watch a project or follow a creator to fill this feed. The feed uses this browser’s watches and follows.</p>
        </div>
    </section>
    @endif
@endsection
