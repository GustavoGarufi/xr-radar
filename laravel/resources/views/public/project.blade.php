@extends('layouts.public')
@section('title', $project->full_name.' — XR Radar')
@section('content')
    @php
        $tab = $tab ?? 'overview';
        $overview = $tab === 'overview';
        $sectionItems = [];
        if ($overview) {
            $sectionItems[] = ['label' => 'Overview', 'href' => '#overview', 'current' => true];
            $sectionItems[] = ['label' => 'Growth', 'href' => '#growth'];
            $sectionItems[] = ['label' => 'Contributors', 'href' => '#contributors'];
            $sectionItems[] = ['label' => 'Contribute', 'href' => '#contribute'];
        } else {
            $sectionItems[] = ['label' => 'Overview', 'href' => route('project', $project->id)];
        }
        $sectionItems[] = ['label' => 'Issues', 'href' => route('project', ['id' => $project->id, 'tab' => 'issues']), 'current' => $tab === 'issues'];
        $sectionItems[] = ['label' => 'Pull requests', 'href' => route('project', ['id' => $project->id, 'tab' => 'pulls']), 'current' => $tab === 'pulls'];
        if ($overview) {
            $sectionItems[] = ['label' => 'Forks', 'href' => '#forks'];
            $sectionItems[] = ['label' => 'Releases', 'href' => '#releases'];
            $sectionItems[] = ['label' => 'Related', 'href' => '#related'];
        }
        $sectionItems[] = ['label' => 'Health', 'href' => route('project', ['id' => $project->id, 'tab' => 'health']), 'current' => $tab === 'health'];
        $recentActivity = $project->pushed_at ? radar_date($project->pushed_at->utc()) : 'Unknown';
        $contributorTotal = $contributorView['contributor_total'] ?? $contributorView['contributors']->count();
        $readmeFallback = rtrim($project->html_url, '/').'#readme';
    @endphp
    <p class="eyebrow"><a href="{{ route('directory') }}">Directory</a></p>
    <section class="hero compact project-hero" id="overview">
        <div class="detail-header">
            <div class="detail-identity">
                @if($project->ownerAccount?->avatar_url)
                    <img class="account-avatar" src="{{ $project->ownerAccount->avatar_url }}" alt="" width="56" height="56">
                @endif
                <div>
                    <div class="project-title-row">
                        <h1>{{ $project->full_name }}</h1>
                    </div>
                    <p class="lede">{{ $project->description ?: 'No description provided.' }}</p>
                    <p class="detail-status">
                        <span class="status-pill">{{ $project->archived ? 'Archived' : 'Active listing' }}</span>
                        <span>{{ $project->license_spdx }}</span>
                        @if($project->ownerAccount)
                            · Owner <a href="{{ route('account', $project->ownerAccount->id) }}">{{ $project->ownerAccount->login }}</a>
                        @else
                            · Owner {{ $project->owner }}
                        @endif
                    </p>
                    <div class="detail-tags">
                        @include('public.partials.language-badges', ['project' => $project])
                        @include('public.partials.topic-badges', ['project' => $project])
                    </div>
                </div>
            </div>
            <div class="detail-toolbar" data-project-id="{{ $project->id }}" @if($project->ownerAccount) data-account-id="{{ $project->ownerAccount->id }}" @endif>
                @include('public.partials.local-actions', ['project' => $project])
                @include('public.partials.compare-toggle', ['project' => $project])
                @if($project->ownerAccount)
                    @include('public.partials.follow-account', ['account' => $project->ownerAccount])
                @endif
                <a class="toolbar-link" href="{{ $project->html_url }}" rel="noreferrer" aria-label="Open on GitHub" title="Open on GitHub">GitHub</a>
                <button type="button" class="toolbar-link" data-readme-open data-readme-url="{{ route('project.readme', $project->id) }}" data-readme-fallback="{{ $readmeFallback }}" aria-label="Preview README" title="README">README</button>
            </div>
        </div>
        @include('public.partials.info-tip', [
            'label' => 'About project actions',
            'text' => 'Star, watch, and creator follow are stored in this browser. Follow requires a durable account ID. GitHub login is not required. README preview uses GitHub’s official README API on demand and never exposes collector credentials.',
        ])
    </section>

    @include('public.partials.section-nav', ['items' => $sectionItems, 'label' => 'Project sections'])

    <div class="surface-head">
        <h2>Project metrics</h2>
        @include('public.partials.info-tip', [
            'label' => 'About project metrics',
            'text' => 'Stars, forks, and license come from stored GitHub observations. Collected open issues exclude pull requests. Open bugs are open issues labeled bug. GitHub’s repository open-issue count includes pull requests and is stored separately. Difficulty is a labeled hint from open issues, stars, and recent pushes. It is not a quality score. Missing counts stay blank. /api/v1/projects/{id} returns the same collected issue counts.',
        ])
    </div>
    <section class="metrics metrics-compact">
        <div class="metric"><span>Stars</span><strong>{{ $project->stars ?? '—' }}</strong></div>
        <div class="metric"><span>Forks</span><strong>{{ $project->forks ?? '—' }}</strong></div>
        <div class="metric"><span>Contributors</span><strong>{{ $contributorView['never_collected'] ? '—' : $contributorTotal }}</strong></div>
        <div class="metric"><span>Open issues</span><strong>{{ $project->open_issue_count ?? '—' }}</strong></div>
        <div class="metric"><span>Recent activity</span><strong>{{ $recentActivity }}</strong></div>
    </section>
    <details class="diag-details">
        <summary>More metrics and collection notes</summary>
        <section class="metrics">
            <div class="metric"><span>License</span><strong>{{ $project->license_spdx }}</strong></div>
            <div class="metric"><span>Archive</span><strong>{{ $project->archived ? 'Archived' : 'Active listing' }}</strong></div>
            <div class="metric"><span>Open bugs</span><strong>{{ $project->open_bug_count ?? '—' }}</strong></div>
            <div class="metric"><span>Difficulty</span><strong>{{ $difficulty['label'] }}</strong></div>
            <div class="metric"><span>24-hour fork change</span><strong>{{ ($contribution['forks']['growth_1d']['status'] ?? '') === 'known' ? $contribution['forks']['growth_1d']['absolute'] : 'Unknown' }}</strong></div>
            <div class="metric"><span>7-day fork change</span><strong>{{ ($contribution['forks']['growth_7d']['status'] ?? '') === 'known' ? $contribution['forks']['growth_7d']['absolute'] : 'Unknown' }}</strong></div>
            <div class="metric"><span>30-day fork change</span><strong>{{ ($contribution['forks']['growth_30d']['status'] ?? '') === 'known' ? $contribution['forks']['growth_30d']['absolute'] : 'Unknown' }}</strong></div>
            <div class="metric"><span>Fork-to-star</span><strong>{{ $contribution['forks']['fork_to_star'] ?? '—' }}</strong></div>
            <div class="metric"><span>Observed new forks, 30 days</span><strong>{{ $contribution['forks']['observed_new_forks']['count'] ?? 'Unknown' }}</strong></div>
        </section>
        <p class="hint">Collected open issues exclude pull requests. Open bugs are open issues labeled <code>bug</code>. Counts come from GitHub search and stay blank until collected. GitHub’s repository metadata count includes pull requests and is not this figure. Difficulty uses open issues, stars, and whether the repository was pushed in the last 30 days. {{ $difficulty['detail'] }} {{ $contribution['forks']['history_note'] }}</p>
    </details>

    @if($overview)
    <section class="panel" id="signals">
        <div class="surface-head">
            <h2>Signals</h2>
            @include('public.partials.info-tip', [
                'label' => 'About project signals',
                'text' => 'Recently active means a push within 30 days. Metadata is fresh only after a successful repository refresh inside the '.config('radar.freshness_hours').'-hour window. Discovery observations do not count as refreshes. A missing successful refresh is labeled separately from stale. Release, language, issue-count, contributor, issue-history, pull-request, community, and compatibility freshness use their own success timestamps. A completed metadata refresh does not mark those domains fresh. These are maintenance signals, not a quality score. Seven-day change needs two valid star counts seven UTC days apart. Star and Watch stay in this browser. /api/v1 project payloads include last_successful_refresh_at and the same freshness state.',
            ])
        </div>
        <dl class="facts">
            <div><dt>GitHub created</dt><dd>{{ radar_date($project->github_created_at?->utc()) }}</dd></div>
            <div><dt>Last activity</dt><dd>{{ $project->pushed_at?->utc()->toIso8601String() ?: 'Unknown activity' }}</dd></div>
            <div><dt>License</dt><dd>{{ $project->license_spdx }}</dd></div>
            <div><dt>Languages</dt><dd>@include('public.partials.language-badges', ['project' => $project, 'showAll' => true])</dd></div>
            <div><dt>Topics</dt><dd>@include('public.partials.topic-badges', ['project' => $project])</dd></div>
            <div><dt>Maintenance</dt><dd>{{ $project->archived ? 'Archived' : 'Active listing' }}</dd></div>
            <div><dt>Data freshness</dt><dd class="{{ $project->metadataNeverRefreshed() ? 'never-refreshed' : ($project->metadataIsStale() ? 'stale' : '') }}">{{ $project->metadataFreshnessLabel() }}</dd></div>
        </dl>
        @if($project->metadataIsStale() || $project->metadataNeverRefreshed())
            <p class="{{ $project->metadataNeverRefreshed() ? 'never-refreshed' : 'stale' }}">{{ $project->metadataFreshnessLabel() }}</p>
        @endif
        <details class="diag-details">
            <summary>Collection diagnostics</summary>
            <dl class="facts">
                <div><dt>First seen</dt><dd>{{ $project->first_seen_at?->utc()->toIso8601String() }}</dd></div>
                <div><dt>Last observation</dt><dd>{{ $project->last_observed_at?->utc()->toIso8601String() }}</dd></div>
                <div><dt>Last successful refresh</dt><dd class="{{ $project->metadataNeverRefreshed() ? 'never-refreshed' : ($project->metadataIsStale() ? 'stale' : '') }}">{{ $project->last_successful_refresh_at?->utc()->toIso8601String() ?: 'Never refreshed' }}</dd></div>
                <div><dt>Last release check</dt><dd class="{{ $project->releasesAreStale() ? 'stale' : '' }}">{{ $project->last_release_check_at?->utc()->toIso8601String() ?: 'Not checked' }}</dd></div>
                <div><dt>Last language success</dt><dd class="{{ $project->languagesAreStale() ? 'stale' : '' }}">{{ $project->last_language_success_at?->utc()->toIso8601String() ?: 'Not collected' }}</dd></div>
                <div><dt>Last issue success</dt><dd class="{{ $project->issuesAreStale() ? 'stale' : '' }}">{{ $project->last_issue_success_at?->utc()->toIso8601String() ?: 'Not collected' }}</dd></div>
                <div><dt>Last contributor success</dt><dd class="{{ $project->contributorsAreStale() ? 'stale' : '' }}">{{ $project->last_contributor_success_at?->utc()->toIso8601String() ?: 'Not collected' }}</dd></div>
                <div><dt>Last issue-history success</dt><dd class="{{ $project->issueHistoryAreStale() ? 'stale' : '' }}">{{ $project->issueHistoryFreshnessLabel() }}</dd></div>
                <div><dt>Last pull-request success</dt><dd class="{{ $project->pullsAreStale() ? 'stale' : '' }}">{{ $project->pullFreshnessLabel() }}</dd></div>
                <div><dt>Last community success</dt><dd class="{{ $project->communityAreStale() ? 'stale' : '' }}">{{ $project->last_community_success_at?->utc()->toIso8601String() ?: 'Not collected' }}</dd></div>
                <div><dt>Last compatibility success</dt><dd class="{{ $project->compatibilityAreStale() ? 'stale' : '' }}">{{ $project->last_compatibility_success_at?->utc()->toIso8601String() ?: 'Not collected' }}</dd></div>
            </dl>
        </details>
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

    <section class="panel" id="growth">
        <div class="panel-head">
            <div class="surface-head">
                <h2>Growth</h2>
                @include('public.partials.info-tip', [
                    'label' => 'About growth',
                    'text' => 'The chart plots stored observations for the selected range. Gaps stay visible and are not filled. Missing values stay blank and are never replaced with zero. Contributor growth uses comparable stored snapshots, not collection-cap changes. Series appear only when stored data supports them.',
                ])
            </div>
            <nav class="range" aria-label="Chart range">
                @foreach(['7','30','90','365'] as $days)
                    <a href="{{ route('project', ['id' => $project->id, 'range' => $days]) }}" @if($range === $days) aria-current="page" @endif>{{ $days }}d</a>
                @endforeach
            </nav>
        </div>
        <div class="growth-controls" data-growth-controls>
            <label>View
                <select data-growth-mode>
                    <option value="absolute">Absolute values</option>
                    <option value="net">Net change</option>
                    <option value="relative">Relative percentage growth</option>
                </select>
            </label>
            <div class="growth-series" role="group" aria-label="Visible series">
                @foreach(['stars' => 'Stars', 'forks' => 'Forks', 'contributors' => 'Observed contributors', 'merged_pulls' => 'Merged pull requests', 'releases' => 'Releases'] as $key => $label)
                    @if(in_array($key, $growthSeries['available'] ?? [], true))
                        <label><input type="checkbox" data-growth-series="{{ $key }}" checked> {{ $label }}</label>
                    @endif
                @endforeach
            </div>
        </div>
        @if($observations->count() < 2)
            <p class="empty">Insufficient history for a trend. Gaps stay visible and are not filled.</p>
        @endif
        <canvas id="project-chart" height="180" aria-label="Project growth over time"></canvas>
        <details class="diag-details">
            <summary>Observation history</summary>
            <div class="table-wrap bounded-scroll">
                <table class="sortable-table" data-bounded-table>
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
            </div>
        </details>
    </section>

    <section class="panel" id="languages">
        <div class="surface-head">
            <h2>Language mix</h2>
            @include('public.partials.info-tip', [
                'label' => 'About language mix',
                'text' => 'Percentages use the stored GitHub language byte counts. They are not estimated. Share change compares with an earlier snapshot when one exists. Missing history stays blank. /api/v1 project payloads include the same language names and byte breakdown.',
            ])
        </div>
        @if($languageMix->isEmpty())
            <p class="status-compact">{{ $project->last_language_success_at ? 'No language byte breakdown is stored for this project.' : 'Languages have not been collected yet.' }}</p>
        @else
            <div class="language-mix">
                <div class="language-chart-box">
                    <canvas id="language-chart" aria-label="Language mix donut chart"></canvas>
                </div>
                <div class="table-wrap">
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
            </div>
        @endif
        <div class="surface-head">
            <h3>Language mix history</h3>
            @include('public.partials.info-tip', [
                'label' => 'About language mix history',
                'text' => 'Each snapshot is the language byte breakdown stored with that observation. A snapshot is saved when collection records a new observation, or attached to that same UTC day if languages arrive after the observation already exists. Days with no observation stay gaps. Identical payloads stay stored as separate observations. Missing language collection is not treated as unchanged.',
            ])
        </div>
        @if($languageHistory->isEmpty())
            <p class="status-compact">No historic language snapshot is stored yet. A snapshot is saved when collection records a new observation.</p>
        @else
            <div class="snapshot-explorer" data-snapshot-explorer>
                <div class="snapshot-toolbar">
                    <label>Snapshot
                        <select data-snapshot-select></select>
                    </label>
                    <button type="button" data-snapshot-compare>+ Compare snapshot</button>
                    <label data-snapshot-compare-wrap hidden>Compare with
                        <select data-snapshot-compare-select></select>
                    </label>
                </div>
                <p class="hint" data-snapshot-status></p>
                <div class="table-wrap">
                    <table>
                        <caption data-snapshot-caption>Selected language snapshot</caption>
                        <thead><tr><th>Language</th><th>Bytes</th><th>Share</th><th>Change</th></tr></thead>
                        <tbody data-snapshot-body></tbody>
                    </table>
                </div>
            </div>
        @endif
    </section>

    <section class="panel" id="contributors">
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
                    ({{ app(\App\Services\AccountClassifier::class)->classify($contributorView['owner'])['label'] }} · GitHub type {{ $contributorView['owner']->account_type ?: 'unknown' }})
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
            <p class="status-compact">{{ $project->contributorCoverageLabel() }}</p>
        @else
            <p class="hint">{{ $contributorTotal }} stored commit contributors. Showing a bounded page.</p>
            <div class="table-wrap bounded-scroll">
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
                                <span class="account-inline">
                                    @if($row->account->avatar_url)
                                        <img class="account-avatar account-avatar-sm" src="{{ $row->account->avatar_url }}" alt="" width="24" height="24">
                                    @endif
                                    <a href="{{ route('account', $row->account->id) }}">{{ $row->account->login }}</a>
                                </span>
                            @else
                                Unknown account
                            @endif
                        </td>
                        <td>{{ $row->account ? app(\App\Services\AccountClassifier::class)->classify($row->account)['label'].' · GitHub type '.($row->account->account_type ?: 'unknown') : '—' }}</td>
                        <td class="tabular" data-sort-value="{{ $row->contributions }}">{{ $row->contributions }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
            @if($contributorView['contributor_paginator'])
                {{ $contributorView['contributor_paginator']->onEachSide(1)->links('public.pagination') }}
            @endif
            @if($contributorTotal > 5 && request('contributors') !== 'all')
                <p><a href="{{ route('project', ['id' => $project->id, 'contributors' => 'all']) }}#contributors">View all stored contributors</a></p>
            @endif
        @endif
    </section>

    <section class="panel" id="contribute">
        <div class="surface-head">
            <h2>Contribution opportunities</h2>
            @include('public.partials.info-tip', [
                'label' => 'About project contribution opportunities',
                'text' => 'Beginner-friendly and help-wanted lists use stored GitHub label variations. Guidelines appear when a community snapshot reported a contributing file. Issue closure time is the stored time from issue creation to close. Maintainer response time is a different metric and stays unknown unless a stored maintainer reply exists.',
            ])
        </div>
        <p>Issue closure time: {{ $contribution['responsiveness']['label'] }}. Maintainer response time: Unknown.</p>
        @if($project->issueHistoryNeverCollected() && $contribution['opportunities']->isEmpty())
            <p class="status-compact">Issue history has not been collected yet.</p>
        @else
            <p class="hint">{{ $contribution['coverage_note'] }}</p>
        @endif
        @if($contribution['guidelines']['available'])
            <p>Contribution guidelines: <a href="{{ $contribution['guidelines']['url'] }}" rel="noreferrer">CONTRIBUTING.md on GitHub</a></p>
        @else
            <p class="status-compact">{{ $contribution['guidelines']['note'] }}</p>
        @endif
        <div class="opportunity-filters" data-opportunity-filters>
            <button type="button" data-opportunity-filter="all" aria-pressed="true">All</button>
            <button type="button" data-opportunity-filter="beginner" aria-pressed="false">Beginner-friendly issues</button>
            <button type="button" data-opportunity-filter="help_wanted" aria-pressed="false">Help wanted issues</button>
            <button type="button" data-opportunity-filter="other" aria-pressed="false">Other opportunities</button>
        </div>
        <ul class="release-list" data-opportunity-list>
            @forelse($contribution['opportunities'] as $issue)
                @php
                    $types = $issue['types'] ?? [];
                    $kind = in_array('beginner', $types, true) ? 'beginner' : (in_array('help_wanted', $types, true) ? 'help_wanted' : 'other');
                @endphp
                <li data-opportunity-kind="{{ $kind }}">
                    <a href="{{ $issue['html_url'] }}" rel="noreferrer">#{{ $issue['number'] }} {{ $issue['title'] }}</a>
                    <span>{{ implode(', ', $issue['labels'] ?? $types) }}</span>
                </li>
            @empty
                <li class="empty">No stored open issues currently carry a published opportunity label.</li>
            @endforelse
        </ul>
        <h3>Beginner-friendly issues</h3>
        <ul class="release-list" data-bounded-list>
            @forelse($contribution['beginner'] as $issue)
                <li><a href="{{ $issue['html_url'] }}" rel="noreferrer">#{{ $issue['number'] }} {{ $issue['title'] }}</a></li>
            @empty
                <li class="empty">No stored open beginner-label variations.</li>
            @endforelse
        </ul>
        <h3>Help wanted issues</h3>
        <ul class="release-list" data-bounded-list>
            @forelse($contribution['help_wanted'] as $issue)
                <li><a href="{{ $issue['html_url'] }}" rel="noreferrer">#{{ $issue['number'] }} {{ $issue['title'] }}</a></li>
            @empty
                <li class="empty">No stored open help-wanted label variations.</li>
            @endforelse
        </ul>
    </section>

    <section class="panel" id="forks">
        <div class="surface-head">
            <h2>Fork relationships</h2>
            @include('public.partials.info-tip', [
                'label' => 'About fork relationships',
                'text' => 'Lineage edges connect this repository to stored public forks. Developer participation stays on the account graph. A fork is not treated as actively developed merely because it was synchronized with upstream. Traversal stays on the bounded stored list.',
            ])
        </div>
        @if(($contribution['fork_rows']['status'] ?? '') === 'unknown')
            <p class="status-compact">{{ $contribution['fork_rows']['note'] }}</p>
        @else
            <p class="hint">{{ $contribution['fork_rows']['note'] }}</p>
        @endif
        @if($project->parent_full_name || $project->source_full_name)
            <p>Upstream:
                @if($project->parent_full_name)
                    parent <a href="https://github.com/{{ $project->parent_full_name }}" rel="noreferrer">{{ $project->parent_full_name }}</a>
                @endif
                @if($project->source_full_name)
                    · root <a href="https://github.com/{{ $project->source_full_name }}" rel="noreferrer">{{ $project->source_full_name }}</a>
                @endif
            </p>
        @endif
        @if(($forkGraph['nodes'] ?? []) !== [] && (($forkGraph['stored'] ?? 0) > 0 || $project->parent_full_name || $project->source_full_name))
            <p class="hint">{{ $forkGraph['note'] }} Showing {{ $forkGraph['shown'] }} of {{ $forkGraph['stored'] }} stored forks.</p>
            <div class="lineage-filters" data-lineage-filters>
                <label><input type="checkbox" data-lineage-filter="active"> Active or significant forks</label>
            </div>
            <svg class="fork-lineage" viewBox="0 0 720 220" role="img" aria-label="Fork lineage graph">
                @foreach($forkGraph['edges'] as $index => $edge)
                    @php
                        $sourceIndex = collect($forkGraph['nodes'])->search(fn ($node) => $node['id'] === $edge['source']);
                        $targetIndex = collect($forkGraph['nodes'])->search(fn ($node) => $node['id'] === $edge['target']);
                        $sx = 80 + (($sourceIndex % 6) * 110);
                        $sy = 40 + (int) floor($sourceIndex / 6) * 70;
                        $tx = 80 + (($targetIndex % 6) * 110);
                        $ty = 40 + (int) floor($targetIndex / 6) * 70;
                        if (($forkGraph['nodes'][$sourceIndex]['role'] ?? '') === 'center') { $sx = 360; $sy = 110; }
                        if (($forkGraph['nodes'][$targetIndex]['role'] ?? '') === 'center') { $tx = 360; $ty = 110; }
                    @endphp
                    <line class="fork-edge-{{ $edge['kind'] }}" x1="{{ $sx }}" y1="{{ $sy }}" x2="{{ $tx }}" y2="{{ $ty }}" stroke="{{ $edge['kind'] === 'lineage' ? '#0f5f5c' : '#8a4b12' }}" stroke-width="2" @if($edge['kind'] === 'lineage') stroke-dasharray="6 4" @endif></line>
                @endforeach
                @foreach($forkGraph['nodes'] as $index => $node)
                    @php
                        $x = ($node['role'] ?? '') === 'center' ? 360 : 80 + (($index % 6) * 110);
                        $y = ($node['role'] ?? '') === 'center' ? 110 : 40 + (int) floor($index / 6) * 70;
                    @endphp
                    <circle cx="{{ $x }}" cy="{{ $y }}" r="{{ ($node['kind'] ?? '') === 'developer' ? 7 : 10 }}" fill="{{ ($node['kind'] ?? '') === 'developer' ? '#8a4b12' : '#0f5f5c' }}"></circle>
                    <text x="{{ $x + 12 }}" y="{{ $y + 4 }}" font-size="11">{{ \Illuminate\Support\Str::limit($node['label'], 18) }}</text>
                @endforeach
            </svg>
            <p class="hint">Dashed teal edges are repository lineage. Solid brown edges are developer participation. Circles distinguish repositories from fork owners.</p>
            @if(($forkGraph['stored'] ?? 0) > ($forkGraph['shown'] ?? 0) && empty($forkGraph['expanded']))
                <p><a href="{{ route('project', ['id' => $project->id, 'forks' => 'expanded']) }}#forks">Show more stored forks</a></p>
            @elseif(! empty($forkGraph['expanded']))
                <p><a href="{{ route('project', $project->id) }}#forks">Show fewer stored forks</a></p>
            @endif
        @endif
        <div class="table-wrap bounded-scroll">
            <table data-bounded-table>
                <thead><tr><th>Fork</th><th>Owner</th><th>Stars</th><th>Labels</th></tr></thead>
                <tbody>
                @forelse($contribution['fork_rows']['rows'] as $fork)
                    <tr data-fork-labels="{{ implode(' ', $fork['labels']) }}">
                        <td><a href="{{ $fork['html_url'] }}" rel="noreferrer">{{ $fork['full_name'] }}</a></td>
                        <td>{{ $fork['owner'] }}</td>
                        <td class="tabular">{{ $fork['stars'] ?? '—' }}</td>
                        <td>{{ implode(', ', $fork['labels']) ?: 'No activity labels' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">{{ $contribution['fork_rows']['status'] === 'unknown' ? 'Fork lineage has not been collected yet.' : 'No public forks were stored for this project.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel" id="related">
        <div class="surface-head">
            <h2>Related through shared owners</h2>
            @include('public.partials.info-tip', [
                'label' => 'About shared owners',
                'text' => 'These publicly visible projects share this repository owner account ID. Shared owners are labeled separately from shared commit contributors. Hidden, private, and unrecognized-license projects never appear. /api/v1/projects/{id}/related returns the same edges.',
            ])
        </div>
        @if($relatedView['shared_owners']->isEmpty())
            <p class="status-compact">No other publicly visible project shares this owner.</p>
        @else
            <div class="table-wrap bounded-scroll">
                <table class="sortable-table" data-bounded-table>
                    <caption>Projects with the same owner</caption>
                    <thead><tr>
                        <th data-sort-type="text">Project</th>
                        <th data-sort-type="text">Relationship</th>
                    </tr></thead>
                    <tbody>
                    @foreach($relatedView['shared_owners'] as $row)
                        <tr>
                            <td>
                                <span class="project-name-row">
                                    <a href="{{ route('project', $row['project_id']) }}">{{ $row['full_name'] }}</a>
                                    @include('public.partials.compare-toggle', ['projectId' => $row['project_id'], 'fullName' => $row['full_name'], 'name' => $row['full_name']])
                                </span>
                            </td>
                            <td>{{ $row['role_label'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $relatedView['shared_owners']->onEachSide(1)->links('public.pagination') }}
        @endif
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Related through shared contributors</h2>
            @include('public.partials.info-tip', [
                'label' => 'About shared commit contributors',
                'text' => 'These publicly visible projects share at least one stored commit contributor from the latest snapshot. Shared commit contributors are labeled separately from shared owners. A pair is marked incomplete when contributor coverage is missing, stale, or capped. No follower graph is collected. /api/v1/projects/{id}/related returns the same edges.',
            ])
        </div>
        @if($relatedView['source_contributor_incomplete'])
            <p class="status-compact">Contributor coverage for this project is incomplete. Related contributor edges stay marked incomplete.</p>
        @endif
        @if($relatedView['shared_contributors']->isEmpty())
            <p class="status-compact">No publicly visible project shares a stored commit contributor with this repository.</p>
        @else
            <div class="table-wrap bounded-scroll">
                <table class="sortable-table" data-bounded-table>
                    <caption>Projects that share commit contributors</caption>
                    <thead><tr>
                        <th data-sort-type="text">Project</th>
                        <th data-sort-type="text">Relationship</th>
                        <th data-sort-type="number">Shared accounts</th>
                        <th data-sort-type="text">Coverage</th>
                    </tr></thead>
                    <tbody>
                    @foreach($relatedView['shared_contributors'] as $row)
                        <tr>
                            <td>
                                <span class="project-name-row">
                                    <a href="{{ route('project', $row['project_id']) }}">{{ $row['full_name'] }}</a>
                                    @include('public.partials.compare-toggle', ['projectId' => $row['project_id'], 'fullName' => $row['full_name'], 'name' => $row['full_name']])
                                </span>
                            </td>
                            <td>{{ $row['role_label'] }}</td>
                            <td class="tabular" data-sort-value="{{ $row['shared_account_count'] }}">{{ $row['shared_account_count'] }}</td>
                            <td>{{ $row['incomplete'] ? 'Incomplete' : 'Stored snapshot' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $relatedView['shared_contributors']->onEachSide(1)->links('public.pagination') }}
        @endif
    </section>

    <section class="panel" id="releases">
        <div class="surface-head">
            <h2>Observed releases</h2>
            @include('public.partials.info-tip', [
                'label' => 'About observed releases',
                'text' => 'History lists releases seen on the first GitHub page. Drafts are excluded. An empty list means no published release has been observed yet.',
            ])
        </div>
        @if($project->releases->isEmpty())
            <p class="status-compact">{{ $project->last_release_success_at ? 'No published releases observed.' : 'Releases have not been collected yet.' }}</p>
        @else
            <ul class="release-list" data-bounded-list>
                @foreach($project->releases as $release)
                    <li>
                        <a href="{{ $release->html_url }}">{{ $release->tag_name }}</a>
                        <span>{{ $release->name }}</span>
                        @if($release->prerelease)<em>Prerelease</em>@endif
                        <time>{{ radar_date($release->published_at?->utc()) }}</time>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
    @endif

    @if($tab === 'issues')
        <section class="panel" id="issues">
            <div class="surface-head">
                <h2>Issues</h2>
                @include('public.partials.info-tip', [
                    'label' => 'About stored issues',
                    'text' => 'These rows come from GitHub issue lists. Pull requests are dropped from this table and stored on the pull request tab. Coverage and the last since cursor are shown. A capped sync stays incomplete. Opportunity labels come from GitHub. /api/v1/projects/{id}/issues returns the same stored rows.',
                ])
            </div>
            <p class="hint">Coverage: {{ $issueView['coverage'] }}. {{ $project->issueHistoryFreshnessLabel() }}. Last since cursor: {{ $issueView['since']?->utc()->toIso8601String() ?: 'none yet' }}. {{ $issueView['sample_note'] }}</p>
            <form class="filters" method="get" action="{{ route('project', $project->id) }}">
                <input type="hidden" name="tab" value="issues">
                <label>State
                    <select name="issue_state">
                        <option value="">Any</option>
                        <option value="open" @selected(($issueState ?? '') === 'open')>Open</option>
                        <option value="closed" @selected(($issueState ?? '') === 'closed')>Closed</option>
                    </select>
                </label>
                <label>Bugs
                    <select name="issue_bugs">
                        <option value="">Any issue</option>
                        <option value="1" @selected(! empty($issueBugs))>Labeled bug</option>
                    </select>
                </label>
                <button type="submit">Apply</button>
            </form>
            <div class="table-wrap bounded-scroll">
            <table class="sortable-table" data-bounded-table>
                <caption>Stored issues</caption>
                <thead><tr>
                    <th data-sort-type="number">Number</th>
                    <th data-sort-type="text">Title</th>
                    <th data-sort-type="text">State</th>
                    <th data-sort-type="text">Labels</th>
                    <th data-sort-type="text">Reporter</th>
                    <th data-sort-type="text">Closer</th>
                </tr></thead>
                <tbody>
                @forelse($issueView['issues'] as $issue)
                    <tr>
                        <td class="tabular"><a href="{{ $issue->html_url }}" rel="noreferrer">{{ $issue->number }}</a></td>
                        <td>{{ $issue->title }}</td>
                        <td>{{ $issue->state }}</td>
                        <td>{{ implode(', ', $issue->labels ?? []) ?: '—' }}</td>
                        <td>
                            @if($issue->reporter)
                                <a href="{{ route('account', $issue->reporter->id) }}">{{ $issue->reporter->login }}</a>
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            @if($issue->closer)
                                <a href="{{ route('account', $issue->closer->id) }}">{{ $issue->closer->login }}</a>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">{{ $issueView['never_collected'] ? 'Issue history has not been collected yet.' : 'No issues are stored for this project.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
        </section>
        <section class="panel">
            <div class="surface-head">
                <h2>Contribution opportunities</h2>
                @include('public.partials.info-tip', [
                    'label' => 'About contribution opportunities',
                    'text' => 'Open issues whose stored GitHub labels match contribution variations, including good first issue, help wanted, beginner, easy, documentation, testing, and bug. Labels come from GitHub. The difficulty hint is not used. /api/v1/projects/{id}/opportunities uses the stored opportunity flag.',
                ])
            </div>
            <ul class="release-list">
                @forelse($opportunityView['opportunities'] as $issue)
                    <li>
                        <a href="{{ $issue->html_url }}" rel="noreferrer">#{{ $issue->number }} {{ $issue->title }}</a>
                        <span>{{ implode(', ', $issue->labels ?? []) }}</span>
                    </li>
                @empty
                    <li class="empty">No stored open issues currently carry a published opportunity label.</li>
                @endforelse
            </ul>
        </section>
    @endif

    @if($tab === 'pulls')
        <section class="panel" id="pulls">
            <div class="surface-head">
                <h2>Pull requests</h2>
                @include('public.partials.info-tip', [
                    'label' => 'About stored pull requests',
                    'text' => 'These rows come from GitHub pull request lists. Author, merger, and sampled reviewers stay distinct roles. Coverage and the last since cursor are shown. Review sampling is incomplete by design. /api/v1/projects/{id}/pulls returns the same stored rows.',
                ])
            </div>
            <p class="hint">Coverage: {{ $pullView['coverage'] }}. {{ $project->pullFreshnessLabel() }}. Last since cursor: {{ $pullView['since']?->utc()->toIso8601String() ?: 'none yet' }}. {{ $pullView['sample_note'] }}</p>
            <div class="table-wrap bounded-scroll">
            <table class="sortable-table" data-bounded-table>
                <caption>Stored pull requests</caption>
                <thead><tr>
                    <th data-sort-type="number">Number</th>
                    <th data-sort-type="text">Title</th>
                    <th data-sort-type="text">State</th>
                    <th data-sort-type="text">Author</th>
                    <th data-sort-type="text">Merger</th>
                    <th data-sort-type="text">Reviews</th>
                </tr></thead>
                <tbody>
                @forelse($pullView['pulls'] as $pull)
                    <tr>
                        <td class="tabular"><a href="{{ $pull->html_url }}" rel="noreferrer">{{ $pull->number }}</a></td>
                        <td>{{ $pull->title }}@if($pull->draft) · draft @endif</td>
                        <td>{{ $pull->merged_at ? 'merged' : $pull->state }}</td>
                        <td>
                            @if($pull->author)
                                <a href="{{ route('account', $pull->author->id) }}">{{ $pull->author->login }}</a>
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            @if($pull->merger)
                                <a href="{{ route('account', $pull->merger->id) }}">{{ $pull->merger->login }}</a>
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            @if($pull->reviews_sampled)
                                {{ $pull->reviews->count() }} sampled
                                @foreach($pull->reviews as $review)
                                    @if($review->reviewer)
                                        · <a href="{{ route('account', $review->reviewer->id) }}">{{ $review->reviewer->login }}</a>
                                    @endif
                                @endforeach
                            @else
                                Not sampled
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">{{ $pullView['never_collected'] ? 'Pull request history has not been collected yet.' : 'No pull requests are stored for this project.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
        </section>
    @endif

    @if($tab === 'health')
        <section class="panel" id="health">
            <div class="surface-head">
                <h2>Project health</h2>
                @include('public.partials.info-tip', [
                    'label' => 'About project health',
                    'text' => 'Each signal is listed separately. Community file share is the share of recommended files present, not maintenance quality. Difficulty remains one labeled input. Responsiveness stays unknown until issues are collected. Missing values stay blank. /api/v1/projects/{id}/health returns the same signals.',
                ])
            </div>
            <p class="hint">Issue coverage: {{ $healthView['issue_coverage'] }}. Pull request coverage: {{ $healthView['pull_coverage'] }}. Community coverage: {{ $healthView['community_coverage'] }}.</p>
            <dl class="facts">
                @foreach($healthView['signals'] as $signal)
                    <div>
                        <dt>{{ $signal['label'] }}</dt>
                        <dd>
                            @if($signal['value'] === null)
                                —
                            @elseif(is_bool($signal['value']))
                                {{ $signal['value'] ? 'Present' : 'Absent' }}
                            @else
                                {{ $signal['value'] }}
                            @endif
                            @if(! empty($signal['note']))
                                <span class="hint">{{ $signal['note'] }}</span>
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>
    <section class="panel">
        <div class="surface-head">
            <h2>Documented compatibility</h2>
            @include('public.partials.info-tip', [
                'label' => 'About documented compatibility',
                'text' => 'Facts come from stored README or manifest text collected with GitHub contents and readme endpoints. Each fact cites a stored source path, URL, excerpt, and observed time. Absence means not documented here, not incompatible. XR Radar does not execute repository code. /api/v1/projects/{id}/compatibility returns the same facts.',
            ])
        </div>
        <p class="hint">{{ $compatibilityView['sample_note'] }}</p>
        @if($compatibilityView['facts']->isEmpty())
            <p class="empty">{{ $compatibilityView['empty_note'] }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <caption>Documented compatibility facts</caption>
                    <thead>
                        <tr>
                            <th>Kind</th>
                            <th>Documented name</th>
                            <th>Source path</th>
                            <th>Excerpt</th>
                            <th>Observed</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($compatibilityView['facts'] as $fact)
                        <tr>
                            <td>{{ $fact->fact_kind }}</td>
                            <td>{{ $fact->display_value }}</td>
                            <td><a href="{{ $fact->source_url }}" rel="noreferrer">{{ $fact->source_path }}</a></td>
                            <td>{{ $fact->excerpt }}</td>
                            <td>{{ radar_date($fact->observed_at?->utc()) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
    @endif

    <dialog class="readme-drawer" data-readme-drawer>
        <form method="dialog" class="readme-drawer-bar">
            <strong>README preview</strong>
            <button type="submit">Close</button>
        </form>
        <p class="hint" data-readme-status>Open README to load the official GitHub document.</p>
        <article class="readme-body" data-readme-body></article>
        <p><a data-readme-fallback-link href="{{ $readmeFallback }}" rel="noreferrer">Open README on GitHub</a></p>
    </dialog>
@endsection

@push('scripts')
@if($overview)
<script type="application/json" id="project-data">@json($growthSeries)</script>
@if($languageMix->isNotEmpty())
<script type="application/json" id="language-data">@json($languageMix)</script>
@endif
@if($languageHistory->isNotEmpty())
<script type="application/json" id="language-history-data">@json($languageHistory)</script>
@endif
@endif
@endpush
