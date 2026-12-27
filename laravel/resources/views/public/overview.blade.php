@extends('layouts.public')
@section('title', 'XR Radar — Overview')
@section('content')
    <section class="hero">
        <p class="eyebrow">Public XR software catalog</p>
        <h1>Find a project, see whether it is moving, and inspect the observations behind the numbers.</h1>
        <p class="lede">Discovery uses bounded GitHub topic samples. Counts are unique projects. A repository can belong to more than one category.</p>
    </section>

    <section class="metrics" aria-label="Catalog metrics">
        <a class="metric" href="{{ route('directory') }}">
            <span>Visible projects</span>
            <strong>{{ number_format($visible_projects) }}</strong>
        </a>
        <a class="metric" href="{{ route('directory', ['discovered_after' => radar_now()->subDays(7)->toDateString()]) }}">
            <span>Discoveries, 7 days</span>
            <strong>{{ number_format($discoveries_7d) }}</strong>
        </a>
        <a class="metric" href="{{ route('directory', ['activity' => 'recent']) }}">
            <span>Recently active</span>
            <strong>{{ number_format($recently_active) }}</strong>
        </a>
        <a class="metric" href="{{ route('directory') }}">
            <span>Recent releases</span>
            <strong>{{ number_format($recent_releases) }}</strong>
        </a>
    </section>

    <div class="grid-2">
        <section class="panel">
            <div class="panel-head">
                <h2>Recent discoveries</h2>
                <a href="{{ route('directory', ['sort' => 'first_seen']) }}">Open directory</a>
            </div>
            @forelse($recent_discovery_list as $project)
                <a class="row-link" href="{{ route('project', $project->id) }}">
                    <span>
                        <strong>{{ $project->full_name }}</strong>
                        <small>{{ $project->description ?: 'No description provided.' }}</small>
                    </span>
                    <span class="tabular">{{ $project->first_seen_at?->utc()->toDateString() }}</span>
                </a>
            @empty
                <p class="empty">No public discoveries yet. Run the offline demo or a collection job.</p>
            @endforelse
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2>Seven-day star change</h2>
            </div>
            <p class="hint">Ranks positive star gains only. Declines stay on the project page. Requires two observations seven UTC days apart, with the latest sample at most 48 hours old.</p>
            @forelse($trending as $row)
                <a class="row-link" href="{{ route('project', $row['project']->id) }}">
                    <span>
                        <strong>{{ $row['project']->full_name }}</strong>
                        <small>{{ $row['from'] }} → {{ $row['to'] }}</small>
                    </span>
                    <span class="tabular gain">+{{ $row['star_gain'] }} stars</span>
                </a>
            @empty
                <p class="empty">Insufficient history for a ranking. Missing endpoints are left unranked.</p>
            @endforelse
        </section>
    </div>

    <div class="grid-2">
        <section class="panel">
            <h2>Categories</h2>
            <p class="hint">A project is counted once in each matching category and once in the overall total.</p>
            <ul class="category-list">
                @foreach($categories as $category)
                    <li>
                        <a href="{{ route('directory', ['category' => $category['slug']]) }}">{{ $category['name'] }}</a>
                        <span class="tabular">{{ $category['count'] }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
        <section class="panel">
            <h2>Daily discoveries</h2>
            <canvas id="history-chart" height="160" aria-label="Daily discovery counts"></canvas>
            <table class="sr-table">
                <caption>Daily discoveries for the last 30 days</caption>
                <thead><tr><th>Date</th><th>Discoveries</th></tr></thead>
                <tbody>
                @foreach($history as $point)
                    <tr><td>{{ $point['date'] }}</td><td>{{ $point['discoveries'] }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </section>
    </div>

    <section class="panel">
        <h2>Source status</h2>
        <div class="source-grid">
            <div>
                <h3>GitHub metadata</h3>
                <p>Last successful acquisition: {{ $sources['github']['last_successful_acquisition'] ?: 'none yet' }}</p>
                <p class="{{ $sources['github']['stale_projects'] ? 'stale' : '' }}">Stale projects: {{ $sources['github']['stale_projects'] }}</p>
            </div>
            <div>
                <h3>WebXR reference</h3>
                @if($webxr?->title)
                    <p>{{ $webxr->title }} · {{ $webxr->published_on?->toDateString() }}</p>
                    <p><a href="{{ $webxr->source_url }}">W3C publication</a> · {{ $webxr->publisher }}</p>
                    <p>Freshness: {{ $webxr->acquired_at?->utc()->toIso8601String() }}</p>
                @else
                    <p class="empty">No successful WebXR metadata yet.</p>
                @endif
                @if($webxr?->last_error_code)
                    <p class="stale">Last attempt failed: {{ $webxr->last_error_code }}. Previous metadata is unchanged.</p>
                @endif
            </div>
        </div>
    </section>
@endsection

@push('scripts')
<script type="application/json" id="history-data">@json($history)</script>
@endpush
