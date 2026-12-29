@extends('layouts.public')
@section('title', 'XR Radar — Emerging')
@section('content')
    <section class="hero compact">
        <h1>Emerging projects</h1>
        <p class="lede">Accepted catalog projects that are distinct from the 90-day star-ranked lookout. XR relevance is required before a repository enters these lists.</p>
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Emerging projects</h2>
            @include('public.partials.info-tip', [
                'label' => 'About emerging projects',
                'text' => 'These are accepted visible projects first seen or created on GitHub in the last 90 days, excluding the separate lookout list. Lookout remains the top 5 visible projects created in 90 days, ranked by stars. /api/v1/emerging returns the same membership.',
            ])
        </div>
        <p class="hint">{{ $lookout_note }} {{ $relevance_note }}</p>
        @include('public.partials.emerging-list', [
            'projects' => $projects,
            'empty' => 'No emerging catalog projects are outside the current lookout list.',
        ])
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>New from established XR contributors</h2>
            @include('public.partials.info-tip', [
                'label' => 'About established-contributor leads',
                'text' => 'These are recent accepted visible projects owned by accounts with stored commit contributions on at least two publicly visible projects. Contributor coverage can still be a sample. A prior contribution is a lead, not automatic catalog membership.',
            ])
        </div>
        @include('public.partials.emerging-list', [
            'projects' => $established_contributors,
            'empty' => 'No recent catalog projects from established XR contributors are stored yet.',
        ])
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>From operator-tracked creators</h2>
            @include('public.partials.info-tip', [
                'label' => 'About tracked-creator leads',
                'text' => 'These are accepted visible catalog projects owned by creators an operator tracks. Browser Follow stays in this browser and does not drive this list. Tracking a creator does not import every repository they own.',
            ])
        </div>
        @include('public.partials.emerging-list', [
            'projects' => $tracked_creators,
            'empty' => 'No accepted catalog projects from operator-tracked creators are stored yet.',
        ])
        <p class="hint">{{ $sample_note }}</p>
    </section>
@endsection
