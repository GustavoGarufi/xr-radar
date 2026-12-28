@extends('layouts.public')
@section('title', $project->full_name.' — XR Radar')
@section('content')
    <p class="eyebrow"><a href="{{ route('directory') }}">Directory</a></p>
    <section class="hero compact">
        <h1>{{ $project->full_name }}</h1>
        <p class="lede">{{ $project->description ?: 'No description provided.' }}</p>
        <p><a href="{{ $project->html_url }}" rel="noreferrer">Open on GitHub</a></p>
        @if($project->ownerAccount)
            <p>Owner: <a href="{{ route('account', $project->ownerAccount->id) }}">{{ $project->ownerAccount->login }}</a>
                @if($project->creatorAccount)
                    · Creator: <a href="{{ route('account', $project->creatorAccount->id) }}">{{ $project->creatorAccount->login }}</a>
                @else
                    · Original creator not established
                @endif
            </p>
            @include('public.partials.follow-account', ['account' => $project->ownerAccount])
        @else
            <p>Owner: {{ $project->owner }} · Original creator not established</p>
        @endif
        @include('public.partials.local-actions', ['project' => $project])
        <p class="hint">Star, watch, and creator follow are stored in this browser. Follow requires a durable account ID. GitHub login is not required.</p>
    </section>

    <div class="surface-head">
        <h2>Project metrics</h2>
        @include('public.partials.info-tip', [
            'label' => 'About project metrics',
            'text' => 'Stars, forks, and license come from stored GitHub observations. Collected open issues exclude pull requests. Open bugs are open issues labeled bug. GitHub’s repository open-issue count includes pull requests and is stored separately. Difficulty is a labeled hint from open issues, stars, and recent pushes. It is not a quality score. Missing counts stay blank. /api/v1/projects/{id} returns the same collected issue counts.',
        ])
    </div>
    <section class="metrics">
        <div class="metric"><span>Stars</span><strong>{{ $project->stars ?? '—' }}</strong></div>
        <div class="metric"><span>Forks</span><strong>{{ $project->forks ?? '—' }}</strong></div>
        <div class="metric"><span>License</span><strong>{{ $project->license_spdx }}</strong></div>
        <div class="metric"><span>Archive</span><strong>{{ $project->archived ? 'Archived' : 'Active listing' }}</strong></div>
        <div class="metric"><span>Open issues</span><strong>{{ $project->open_issue_count ?? '—' }}</strong></div>
        <div class="metric"><span>Open bugs</span><strong>{{ $project->open_bug_count ?? '—' }}</strong></div>
        <div class="metric"><span>Difficulty</span><strong>{{ $difficulty['label'] }}</strong></div>
    </section>
    <p class="hint">Collected open issues exclude pull requests. Open bugs are open issues labeled <code>bug</code>. Counts come from GitHub search and stay blank until collected. GitHub’s repository metadata count includes pull requests and is not this figure. Difficulty uses open issues, stars, and whether the repository was pushed in the last 30 days. {{ $difficulty['detail'] }}</p>

    <section class="panel">
        <div class="surface-head">
            <h2>Signals</h2>
            @include('public.partials.info-tip', [
                'label' => 'About project signals',
                'text' => 'Recently active means a push within 30 days. Metadata is fresh only after a successful repository refresh inside the '.config('radar.freshness_hours').'-hour window. Discovery observations do not count as refreshes. A missing successful refresh is labeled separately from stale. Release, language, and issue freshness use their own success timestamps. These are maintenance signals, not a quality score. Seven-day change needs two valid star counts seven UTC days apart. Star and Watch stay in this browser. /api/v1 project payloads include last_successful_refresh_at and the same freshness state.',
            ])
        </div>
        <dl class="facts">
            <div><dt>First seen</dt><dd>{{ $project->first_seen_at?->utc()->toIso8601String() }}</dd></div>
            <div><dt>GitHub created</dt><dd>{{ radar_date($project->github_created_at?->utc()) }}</dd></div>
            <div><dt>Last push</dt><dd>{{ $project->pushed_at?->utc()->toIso8601String() ?: 'Unknown activity' }}</dd></div>
            <div><dt>Last observation</dt><dd>{{ $project->last_observed_at?->utc()->toIso8601String() }}</dd></div>
            <div><dt>Last successful refresh</dt><dd class="{{ $project->metadataNeverRefreshed() ? 'never-refreshed' : ($project->metadataIsStale() ? 'stale' : '') }}">{{ $project->last_successful_refresh_at?->utc()->toIso8601String() ?: 'Never refreshed' }}</dd></div>
            <div><dt>Metadata freshness</dt><dd class="{{ $project->metadataNeverRefreshed() ? 'never-refreshed' : ($project->metadataIsStale() ? 'stale' : '') }}">{{ $project->metadataFreshnessLabel() }}</dd></div>
            <div><dt>Last release check</dt><dd class="{{ $project->releasesAreStale() ? 'stale' : '' }}">{{ $project->last_release_check_at?->utc()->toIso8601String() ?: 'Not checked' }}</dd></div>
            <div><dt>Last language success</dt><dd class="{{ $project->languagesAreStale() ? 'stale' : '' }}">{{ $project->last_language_success_at?->utc()->toIso8601String() ?: 'Not collected' }}</dd></div>
            <div><dt>Last issue success</dt><dd class="{{ $project->issuesAreStale() ? 'stale' : '' }}">{{ $project->last_issue_success_at?->utc()->toIso8601String() ?: 'Not collected' }}</dd></div>
            <div><dt>Last contributor success</dt><dd class="{{ $project->contributorsAreStale() ? 'stale' : '' }}">{{ $project->last_contributor_success_at?->utc()->toIso8601String() ?: 'Not collected' }}</dd></div>
            <div><dt>Topics</dt><dd>@include('public.partials.topic-badges', ['project' => $project])</dd></div>
            <div><dt>Languages</dt><dd>@include('public.partials.language-badges', ['project' => $project, 'showAll' => true])</dd></div>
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
        <div class="surface-head">
            <h2>Language mix</h2>
            @include('public.partials.info-tip', [
                'label' => 'About language mix',
                'text' => 'Percentages use the stored GitHub language byte counts. They are not estimated. Share change compares with an earlier snapshot when one exists. Missing history stays blank. /api/v1 project payloads include the same language names and byte breakdown.',
            ])
        </div>
        @if($languageMix->isEmpty())
            <p class="empty">No language byte breakdown is stored for this project.</p>
        @else
            <p class="hint">Percentages use the stored GitHub language byte counts. They are not estimated.</p>
            @if($languageBaseline)
                <p class="hint">Share change compares with the {{ strtolower($languageBaseline['label']) }} snapshot from {{ $languageBaseline['date'] }}.</p>
            @else
                <p class="hint">Share change stays blank until an earlier language snapshot exists.</p>
            @endif
            <div class="language-mix">
                <div class="language-chart-box">
                    <canvas id="language-chart" aria-label="Language mix donut chart"></canvas>
                </div>
                <table>
                    <caption>Current language bytes</caption>
                    <thead><tr><th>Language</th><th>Bytes</th><th>Share</th><th>Share change</th></tr></thead>
                    <tbody>
                    @foreach($languageMix as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="tabular">{{ number_format($row['bytes']) }}</td>
                            <td class="tabular">{{ number_format($row['percent'], 1) }}%</td>
                            <td class="tabular">
                                @if($row['change'] === null || $row['change'] === 0.0)
                                    —
                                @elseif($row['change'] > 0)
                                    <span class="share-up">+{{ number_format($row['change'], 1) }}</span>
                                @else
                                    <span class="share-down">{{ number_format($row['change'], 1) }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if($languageHistory->isEmpty())
            <p class="empty">No historic language snapshot is stored yet. A snapshot is saved when collection records a new observation.</p>
        @else
            <div class="surface-head">
                <h3>Language mix history</h3>
                @include('public.partials.info-tip', [
                    'label' => 'About language mix history',
                    'text' => 'Each snapshot is the language byte breakdown stored with that observation. A snapshot is saved when collection records a new observation.',
                ])
            </div>
            <p class="hint">Each snapshot is the language byte breakdown stored with that observation.</p>
            @foreach($languageHistory as $snapshot)
                <table>
                    <caption>{{ $snapshot['label'] }} · {{ $snapshot['date'] }}</caption>
                    <thead><tr><th>Language</th><th>Bytes</th><th>Share</th></tr></thead>
                    <tbody>
                    @foreach($snapshot['languages'] as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="tabular">{{ number_format($row['bytes']) }}</td>
                            <td class="tabular">{{ number_format($row['percent'], 1) }}%</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endforeach
        @endif
    </section>

    <section class="panel">
        <div class="panel-head">
            <div class="surface-head">
                <h2>Stars and forks</h2>
                @include('public.partials.info-tip', [
                    'label' => 'About stars and forks',
                    'text' => 'The chart plots stored observations for the selected range. Gaps stay visible and are not filled. The observation table lists the same history, with missing values shown as gap.',
                ])
            </div>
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
        <table class="sortable-table">
            <caption>Observation history</caption>
            <thead><tr>
                <th data-sort-type="date">Date</th>
                <th data-sort-type="number">Stars</th>
                <th data-sort-type="number">Forks</th>
            </tr></thead>
            <tbody>
            @forelse($observations as $row)
                <tr>
                    <td data-sort-value="{{ $row->observed_on->toDateString() }}">{{ radar_date($row->observed_on) }}</td>
                    <td class="tabular" data-sort-value="{{ $row->stars ?? '' }}">{{ $row->stars ?? 'gap' }}</td>
                    <td class="tabular" data-sort-value="{{ $row->forks ?? '' }}">{{ $row->forks ?? 'gap' }}</td>
                </tr>
            @empty
                <tr><td colspan="3">No observations recorded.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Maintainers and commit contributors</h2>
            @include('public.partials.info-tip', [
                'label' => 'About maintainers and commit contributors',
                'text' => 'This thin maintainer view lists the repository owner and stored commit contributors only. GitHub contributor statistics can be a few hours old. Anonymous authors stay in a separate remainder and are not invented as accounts. Empty or unavailable lists stay empty with a coverage reason. They are not shown as zero. Commit counts are participation signals, not a quality score. Hidden, private, and unrecognized-license projects stay unpublished. /api/v1/projects/{id}/contributors returns the same stored list.',
            ])
        </div>
        <p class="hint">{{ $contributorView['cache_delay'] }} Anonymous remainder is counted separately. These are commit contributions, not a quality score.</p>
        <dl class="facts">
            <div><dt>Owner</dt><dd>
                @if($contributorView['owner'])
                    <a href="{{ route('account', $contributorView['owner']->id) }}">{{ $contributorView['owner']->login }}</a>
                    ({{ $contributorView['owner']->account_type ?: 'account' }})
                @else
                    {{ $project->owner }}
                @endif
            </dd></div>
            <div><dt>Original creator</dt><dd>
                @if($contributorView['creator'])
                    <a href="{{ route('account', $contributorView['creator']->id) }}">{{ $contributorView['creator']->login }}</a>
                @else
                    Unknown
                @endif
            </dd></div>
            <div><dt>Anonymous remainder</dt><dd>{{ $contributorView['anonymous_remainder'] ?? '—' }}</dd></div>
            <div><dt>Coverage</dt><dd>{{ $project->contributorCoverageLabel() }}</dd></div>
        </dl>
        @if($contributorView['never_collected'] || $contributorView['contributors']->isEmpty())
            <p class="empty">{{ $project->contributorCoverageLabel() }}</p>
        @else
            <table class="sortable-table">
                <caption>Commit contributors observed on {{ $contributorView['observed_on'] }}</caption>
                <thead><tr>
                    <th data-sort-type="text">Account</th>
                    <th data-sort-type="text">Type</th>
                    <th data-sort-type="number">Commits</th>
                </tr></thead>
                <tbody>
                @foreach($contributorView['contributors'] as $row)
                    <tr>
                        <td>
                            @if($row->account)
                                <a href="{{ route('account', $row->account->id) }}">{{ $row->account->login }}</a>
                            @else
                                Unknown account
                            @endif
                        </td>
                        <td>{{ $row->account?->account_type ?: '—' }}</td>
                        <td class="tabular" data-sort-value="{{ $row->contributions }}">{{ $row->contributions }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Observed releases</h2>
            @include('public.partials.info-tip', [
                'label' => 'About observed releases',
                'text' => 'History lists releases seen on the first GitHub page. Drafts are excluded. An empty list means no published release has been observed yet.',
            ])
        </div>
        <p class="hint">History lists releases seen on the first GitHub page. Drafts are excluded.</p>
        <ul class="release-list">
            @forelse($project->releases as $release)
                <li>
                    <a href="{{ $release->html_url }}">{{ $release->tag_name }}</a>
                    <span>{{ $release->name }}</span>
                    @if($release->prerelease)<em>Prerelease</em>@endif
                    <time>{{ radar_date($release->published_at?->utc()) }}</time>
                </li>
            @empty
                <li class="empty">No published releases observed.</li>
            @endforelse
        </ul>
    </section>
@endsection

@push('scripts')
<script type="application/json" id="project-data">@json($observations->map(fn ($row) => ['date' => $row->observed_on->toDateString(), 'stars' => $row->stars, 'forks' => $row->forks])->values())</script>
@if($languageMix->isNotEmpty())
<script type="application/json" id="language-data">@json($languageMix)</script>
@endif
@endpush
