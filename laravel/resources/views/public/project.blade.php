@extends('layouts.public')
@section('title', $project->full_name.' — XR Radar')
@section('content')
    <p class="eyebrow"><a href="{{ route('directory') }}">Directory</a></p>
    <section class="hero compact">
        <h1>{{ $project->full_name }}</h1>
        <p class="lede">{{ $project->description ?: 'No description provided.' }}</p>
        <p><a href="{{ $project->html_url }}" rel="noreferrer">Open on GitHub</a></p>
    </section>

    <section class="metrics">
        <div class="metric"><span>Stars</span><strong>{{ $project->stars ?? '—' }}</strong></div>
        <div class="metric"><span>Forks</span><strong>{{ $project->forks ?? '—' }}</strong></div>
        <div class="metric"><span>License</span><strong>{{ $project->license_spdx }}</strong></div>
        <div class="metric"><span>Archive</span><strong>{{ $project->archived ? 'Archived' : 'Active listing' }}</strong></div>
    </section>

    <section class="panel">
        <h2>Signals</h2>
        <dl class="facts">
            <div><dt>First seen</dt><dd>{{ $project->first_seen_at?->utc()->toIso8601String() }}</dd></div>
            <div><dt>GitHub created</dt><dd>{{ $project->github_created_at?->utc()->toDateString() }}</dd></div>
            <div><dt>Last push</dt><dd>{{ $project->pushed_at?->utc()->toIso8601String() ?: 'Unknown activity' }}</dd></div>
            <div><dt>Last observation</dt><dd class="{{ $project->metadataIsStale() ? 'stale' : '' }}">{{ $project->last_observed_at?->utc()->toIso8601String() }}</dd></div>
            <div><dt>Last release check</dt><dd class="{{ $project->releasesAreStale() ? 'stale' : '' }}">{{ $project->last_release_check_at?->utc()->toIso8601String() ?: 'Not checked' }}</dd></div>
            <div><dt>Topics</dt><dd>{{ $project->topics->pluck('slug')->join(', ') }}</dd></div>
        </dl>
        <p class="hint">Recently active means a push within 30 days. These are maintenance signals, not a quality score.</p>
        @if($change)
            <p class="{{ $change['star_gain'] < 0 ? 'stale' : '' }}">
                Seven-day change {{ $change['from'] }} → {{ $change['to'] }}:
                {{ $change['star_gain'] > 0 ? '+' : '' }}{{ $change['star_gain'] }} stars
                @if($change['fork_gain'] !== null)
                    · {{ $change['fork_gain'] > 0 ? '+' : '' }}{{ $change['fork_gain'] }} forks
                @endif
            </p>
        @else
            <p class="empty">No seven-day comparison. Both endpoints need a valid star count.</p>
        @endif
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2>Stars and forks</h2>
            <nav class="range" aria-label="Chart range">
                @foreach(['7','30','90','365'] as $days)
                    <a href="{{ route('project', ['id' => $project->id, 'range' => $days]) }}" @if($range === $days) aria-current="page" @endif>{{ $days }}d</a>
                @endforeach
            </nav>
        </div>
        @if($observations->count() < 2)
            <p class="empty">Insufficient history for a trend. Gaps stay visible and are not filled.</p>
        @endif
        <canvas id="project-chart" height="180" aria-label="Stars and forks over time"></canvas>
        <table>
            <caption>Observation history</caption>
            <thead><tr><th>Date</th><th>Stars</th><th>Forks</th></tr></thead>
            <tbody>
            @forelse($observations as $row)
                <tr>
                    <td>{{ $row->observed_on->toDateString() }}</td>
                    <td class="tabular">{{ $row->stars ?? 'gap' }}</td>
                    <td class="tabular">{{ $row->forks ?? 'gap' }}</td>
                </tr>
            @empty
                <tr><td colspan="3">No observations recorded.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <section class="panel">
        <h2>Observed releases</h2>
        <p class="hint">History lists releases seen on the first GitHub page. Drafts are excluded.</p>
        <ul class="release-list">
            @forelse($project->releases as $release)
                <li>
                    <a href="{{ $release->html_url }}">{{ $release->tag_name }}</a>
                    <span>{{ $release->name }}</span>
                    @if($release->prerelease)<em>Prerelease</em>@endif
                    <time>{{ $release->published_at?->utc()->toDateString() }}</time>
                </li>
            @empty
                <li class="empty">No published releases observed.</li>
            @endforelse
        </ul>
    </section>
@endsection

@push('scripts')
<script type="application/json" id="project-data">@json($observations->map(fn ($row) => ['date' => $row->observed_on->toDateString(), 'stars' => $row->stars, 'forks' => $row->forks])->values())</script>
@endpush
