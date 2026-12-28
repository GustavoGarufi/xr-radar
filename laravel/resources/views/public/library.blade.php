@extends('layouts.public')
@section('title', 'XR Radar — Library')
@section('content')
    <section class="hero compact">
        <h1>Library</h1>
        <p class="lede">Starred projects, watched projects, followed creators, and saved searches stay in this browser. Clearing site data deletes this local library.</p>
    </section>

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

    <section class="panel">
        <div class="surface-head">
            <h2>Watched projects</h2>
            @include('public.partials.info-tip', [
                'label' => 'About watched projects',
                'text' => 'Watch marks a project you want to keep an eye on. The Feed page uses this browser’s watches. Hidden, private, and unrecognized-license projects disappear from this library. Clearing site data deletes the local library.',
            ])
        </div>
        <div data-library-watched>
            <p class="empty">No watched projects in this browser yet.</p>
        </div>
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Followed creators</h2>
            @include('public.partials.info-tip', [
                'label' => 'About followed creators',
                'text' => 'Follow is keyed by a durable account ID, not a login string. Follow is unavailable until an account ID exists. GitHub login is not required.',
            ])
        </div>
        <div data-library-followed>
            <p class="empty">No followed creators in this browser yet.</p>
        </div>
    </section>

    <section class="panel">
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
@endsection
