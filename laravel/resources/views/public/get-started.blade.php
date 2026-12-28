@extends('layouts.public')
@section('title', 'XR Radar — Get started')
@section('content')
    <section class="hero compact">
        <p class="eyebrow">How to use the catalog</p>
        <h1>Get started</h1>
        <p class="lede">XR Radar is a public catalog of XR software. Use this page for the first path through the site. Each table, graph, and similar surface also has a small info icon with a local explanation.</p>
    </section>

    <section class="panel">
        <h2>First path</h2>
        <ol class="get-started-steps">
            <li><a href="{{ route('overview') }}">Open Overview</a> to see catalog totals, new projects, and seven-day star gains.</li>
            <li><a href="{{ route('directory') }}">Use Directory</a> to search by name, topic, language, or license. Filters stay in the URL.</li>
            <li>Open a project to inspect stars, forks, languages, releases, observations, and issue counts.</li>
            <li>Use Star or Watch on a project to keep a local shortlist in this browser. Those actions are not GitHub stars or watches.</li>
            <li><a href="{{ route('aggregations') }}">Open Aggregations</a> for language, license, and star summaries of the public catalog.</li>
            <li><a href="/api/v1/overview">Open the API</a> for the same public catalog as JSON, including language breakdowns, collected open-issue and open-bug counts, aggregations, lookout, and freshness. Star and Watch stay in this browser and are not in the public API.</li>
        </ol>
    </section>

    <section class="panel">
        <h2>How to read the numbers</h2>
        <ul class="get-started-notes">
            <li>Counts come from stored GitHub metadata. Discovery is a bounded topic sample, not a complete XR census.</li>
            <li>A project can belong to more than one category or language. Totals count unique projects unless a table says otherwise.</li>
            <li>Missing values stay blank or show as a gap. They are not filled in as zero.</li>
            <li>Metadata is fresh only after a successful repository refresh inside the {{ config('radar.freshness_hours') }}-hour window. Discovery observations do not count as refreshes. Never refreshed is reported separately from stale. Release, language, and issue freshness use their own success timestamps.</li>
            <li>The public directory shows recognized SPDX licenses only. Visibility is never used to infer a license.</li>
            <li>Collected open issues exclude pull requests. GitHub’s repository open-issue count includes pull requests and is a different stored figure. Maintenance signals such as recent pushes, stars, and open issues are not a quality score.</li>
            <li>Look for the ⓘ icon beside a table, graph, metric group, or list when you need the rule behind that surface.</li>
        </ul>
    </section>
@endsection
