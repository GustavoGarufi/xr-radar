@extends('layouts.public')
@section('title', 'XR Radar — Feed')
@section('content')
    <section class="hero compact">
        <h1>Feed</h1>
        <p class="lede">Recent catalog events for projects you watch and creators you follow in this browser. The window is the last {{ $windowDays }} days. This page does not call GitHub.</p>
    </section>

    <section class="panel" data-feed-root>
        <div class="surface-head">
            <h2>Local activity</h2>
            @include('public.partials.info-tip', [
                'label' => 'About the local feed',
                'text' => 'The feed uses this browser’s watches and follows plus stored catalog events: first seen, observations, releases, issues, and pull requests. Hidden projects disappear. Duplicate collection replays do not duplicate feed items. There is no public API of personal feeds. Clearing site data deletes the watches and follows that drive this feed.',
            ])
        </div>
        <p class="hint">Empty until this browser has watches or follows. Events link to catalog pages and show freshness.</p>
        <div data-feed-list>
            <p class="empty">Watch a project or follow a creator to fill this feed. The feed uses this browser’s watches and follows.</p>
        </div>
    </section>
@endsection
