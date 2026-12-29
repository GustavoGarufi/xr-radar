@extends('layouts.public')
@section('title', 'XR Radar — Overview')
@section('content')
    <section class="hero">
        <p class="eyebrow">Public XR software catalog</p>
        <h1>Find a project, see whether it is moving, and inspect the observations behind the numbers.</h1>
        <p class="lede">Counts describe the observed accepted catalog. Discovery still has remaining gaps and is not a complete XR census. A repository can belong to more than one category.</p>
    </section>

    <div class="surface-head">
        <h2>Catalog metrics</h2>
        @include('public.partials.info-tip', [
            'label' => 'About catalog metrics',
            'text' => 'These totals count unique public projects in the observed accepted catalog. Discoveries are projects first seen in the last 7 days. Recently active means a push in the last 30 days. Recent releases counts published releases from the last 30 days. Discovery still has remaining gaps and is not a complete XR census.',
        ])
    </div>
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
        <a class="metric" href="{{ route('directory', ['sort' => 'forks', 'dir' => 'desc']) }}">
            <span>Stored forks</span>
            <strong>{{ $forks_unknown === $visible_projects ? 'Unknown' : number_format($stored_forks) }}</strong>
        </a>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div class="surface-head">
                <h2>New projects to look out for</h2>
                @include('public.partials.info-tip', [
                    'label' => 'About new projects to look out for',
                    'text' => 'Top 5 visible projects created on GitHub in the last 90 days, ranked by stars, then latest push. Star and Watch stay in this browser. The same membership is available at /api/v1/lookout.',
                ])
            </div>
        </div>
        <p class="hint">Top 5 visible projects created on GitHub in the last 90 days, ranked by stars, then latest push. Counts come from the live catalog.</p>
        @forelse($lookout as $project)
            <div class="lookout-row">
                <span class="lookout-project">
                    <span class="project-name-row">
                        <a href="{{ route('project', $project->id) }}"><strong>{{ $project->full_name }}</strong></a>
                        @include('public.partials.compare-toggle', ['project' => $project])
                    </span>
                    <small class="lookout-desc">{{ $project->description ?: 'No description provided.' }}</small>
                </span>
                <span class="lookout-stars tabular">{{ $project->stars ?? '—' }} stars</span>
                <span class="lookout-date tabular">{{ radar_date($project->github_created_at?->utc()) }}</span>
                @include('public.partials.local-actions', ['project' => $project])
            </div>
        @empty
            <p class="empty">No visible projects were created on GitHub in the last 90 days.</p>
        @endforelse
    </section>

    <section class="panel">
        <div class="panel-head">
            <div class="surface-head">
                <h2>Find something to work on</h2>
                @include('public.partials.info-tip', [
                    'label' => 'About contribution picks',
                    'text' => 'These are stored open issues whose GitHub labels match contribution variations such as good first issue, help wanted, beginner, easy, documentation, testing, or bug. The score is an estimate from stored evidence. Unassigned does not mean available. Missing assignment history stays unknown. Contribute filters read stored rows and do not call GitHub.',
                ])
            </div>
            <a href="{{ route('contribute') }}">Open Contribute</a>
        </div>
        @forelse($contribution_picks as $issue)
            <div class="lookout-row">
                <span class="lookout-project">
                    <a href="{{ $issue['html_url'] }}" rel="noreferrer"><strong>#{{ $issue['number'] }} {{ $issue['title'] }}</strong></a>
                    <small class="lookout-desc">{{ $issue['project_name'] }} · {{ implode(', ', $issue['labels']) }} · {{ $issue['assignment']['label'] }}</small>
                </span>
                <span class="lookout-stars tabular">Score {{ $issue['score'] }}</span>
            </div>
        @empty
            <p class="empty">No stored open contribution labels are available yet.</p>
        @endforelse
    </section>

    <section class="panel">
        <div class="panel-head">
            <div class="surface-head">
                <h2>Emerging projects</h2>
                @include('public.partials.info-tip', [
                    'label' => 'About emerging projects',
                    'text' => 'Accepted visible projects first seen or created in the last 90 days, excluding the lookout list above. Lookout stays the separate 90-day star ranking. XR relevance is already required for catalog membership. /api/v1/emerging returns the same lists.',
                ])
            </div>
            <a href="{{ route('emerging') }}">Open emerging</a>
        </div>
        <p class="hint">{{ $emerging['lookout_note'] }} {{ $emerging['relevance_note'] }}</p>
        @include('public.partials.emerging-list', [
            'projects' => $emerging['projects'],
            'empty' => 'No emerging catalog projects are outside the current lookout list.',
        ])
    </section>

    <div class="grid-2">
        <section class="panel compact-list-panel">
            <div class="panel-head">
                <div class="surface-head">
                    <h2>New from established XR contributors</h2>
                    @include('public.partials.info-tip', [
                        'label' => 'About established-contributor leads',
                        'text' => 'Recent accepted visible projects owned by accounts with stored commit contributions on at least two publicly visible projects. Empty while contributor coverage is still a sample.',
                    ])
                </div>
            </div>
            @include('public.partials.emerging-list', [
                'projects' => $emerging['established_contributors'],
                'empty' => 'No recent catalog projects from established XR contributors are stored yet.',
            ])
        </section>
        <section class="panel compact-list-panel">
            <div class="panel-head">
                <div class="surface-head">
                    <h2>From operator-tracked creators</h2>
                    @include('public.partials.info-tip', [
                        'label' => 'About tracked-creator leads',
                        'text' => 'Accepted visible projects owned by operator-tracked creators. Browser Follow does not drive this list. Tracking does not import every repository a creator owns.',
                    ])
                </div>
            </div>
            @include('public.partials.emerging-list', [
                'projects' => $emerging['tracked_creators'],
                'empty' => 'No accepted catalog projects from operator-tracked creators are stored yet.',
            ])
        </section>
    </div>

    <div class="grid-2">
        <section class="panel compact-list-panel">
            <div class="panel-head">
                <div class="surface-head">
                    <h2>Recent discoveries</h2>
                    @include('public.partials.info-tip', [
                        'label' => 'About recent discoveries',
                        'text' => 'These are the newest accepted public projects added to the catalog. First seen is the date XR Radar first stored the repository, which can be later than the GitHub creation date. The list is the observed catalog, not every public XR repository.',
                    ])
                </div>
                <a href="{{ route('directory', ['sort' => 'first_seen']) }}">Open directory</a>
            </div>
            @forelse($recent_discovery_list as $project)
                <div class="row-link compact-list-row">
                    <span class="compact-list-main">
                        <span class="project-name-row">
                            <a href="{{ route('project', $project->id) }}"><strong>{{ $project->full_name }}</strong></a>
                            @include('public.partials.compare-toggle', ['project' => $project])
                        </span>
                        <small class="compact-list-desc">{{ $project->description ?: 'No description provided.' }}</small>
                    </span>
                    <span class="compact-list-meta tabular">{{ radar_date($project->first_seen_at?->utc()) }}</span>
                </div>
            @empty
                <p class="empty">No public discoveries yet. Run the offline demo or a collection job.</p>
            @endforelse
        </section>

        <section class="panel compact-list-panel">
            <div class="panel-head">
                <div class="surface-head">
                    <h2>Seven-day star change</h2>
                    @include('public.partials.info-tip', [
                        'label' => 'About seven-day star change',
                        'text' => 'Ranks positive star gains only. Declines stay on the project page. Requires two observations seven UTC days apart, with the latest sample at most 48 hours old.',
                    ])
                </div>
            </div>
            <p class="hint">Ranks positive star gains only. Declines stay on the project page. Requires two observations seven UTC days apart, with the latest sample at most 48 hours old.</p>
            @forelse($trending as $row)
                <div class="row-link compact-list-row">
                    <span class="compact-list-main">
                        <span class="project-name-row">
                            <a href="{{ route('project', $row['project']->id) }}"><strong>{{ $row['project']->full_name }}</strong></a>
                            @include('public.partials.compare-toggle', ['project' => $row['project']])
                        </span>
                        <small class="compact-list-dates">{{ radar_date($row['from']) }} → {{ radar_date($row['to']) }}</small>
                    </span>
                    <span class="compact-list-meta tabular gain">+{{ $row['star_gain'] }} stars</span>
                </div>
            @empty
                <p class="empty">Insufficient history for a ranking. Missing endpoints are left unranked.</p>
            @endforelse
        </section>
    </div>

    <div class="grid-2">
        <section class="panel">
            <div class="surface-head">
                <h2>Categories</h2>
                @include('public.partials.info-tip', [
                    'label' => 'About categories',
                    'text' => 'A project is counted once in each matching category and once in the overall total. Open a category to filter the directory.',
                ])
            </div>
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
            <div class="surface-head">
                <h2>Daily discoveries</h2>
                @include('public.partials.info-tip', [
                    'label' => 'About daily discoveries',
                    'text' => 'The chart counts public projects first seen on each of the last 30 UTC days. A day with no discoveries stays at zero.',
                ])
            </div>
            <canvas id="history-chart" height="160" aria-label="Daily discovery counts"></canvas>
            <table class="sr-table sortable-table">
                <caption>Daily discoveries for the last 30 days</caption>
                <thead><tr>
                    <th data-sort-type="date">Date</th>
                    <th data-sort-type="number">Discoveries</th>
                </tr></thead>
                <tbody>
                @foreach($history as $point)
                    <tr>
                        <td data-sort-value="{{ $point['date'] }}">{{ radar_date($point['date']) }}</td>
                        <td data-sort-value="{{ $point['discoveries'] }}">{{ $point['discoveries'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    </div>

    <section class="panel">
        <div class="surface-head">
            <h2>Source status</h2>
            @include('public.partials.info-tip', [
                'label' => 'About source status',
                'text' => 'GitHub metadata is fresh only after a successful repository refresh inside the '.$sources['github']['freshness_hours'].'-hour window. Discovery observations do not count as refreshes. Never refreshed is counted separately from stale. The WebXR reference is a separate source snapshot and does not change project counts.',
            ])
        </div>
        <div class="source-grid">
            <div>
                <h3>GitHub metadata</h3>
                <p>Last successful refresh: {{ $sources['github']['last_successful_acquisition'] ?: 'none yet' }}</p>
                <p>Freshness window: {{ $sources['github']['freshness_hours'] }} hours</p>
                <p>Fresh projects: {{ $sources['github']['fresh_projects'] }}</p>
                <p class="{{ $sources['github']['stale_projects'] ? 'stale' : '' }}">Stale projects: {{ $sources['github']['stale_projects'] }}</p>
                <p class="{{ $sources['github']['never_refreshed_projects'] ? 'never-refreshed' : '' }}">Never refreshed: {{ $sources['github']['never_refreshed_projects'] }}</p>
            </div>
            <div>
                <h3>WebXR reference</h3>
                @if($webxr?->title)
                    <p>{{ $webxr->title }} · {{ radar_date($webxr->published_on) }}</p>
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
