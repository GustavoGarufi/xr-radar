@extends('layouts.public')
@section('title', $account->login.' — XR Radar')
@section('content')
    <p class="eyebrow"><a href="{{ route('accounts') }}">Accounts</a></p>
    <section class="hero compact" id="overview">
        <div class="detail-header">
            <div class="detail-identity">
                @if($account->avatar_url)
                    <img class="account-avatar" src="{{ $account->avatar_url }}" alt="" width="64" height="64">
                @endif
                <div>
                    <h1>{{ $account->login }}</h1>
                    <p class="lede">{{ $directory['classification']['label'] ?? $directory['kind_label'] ?? 'Unknown' }} · GitHub type {{ $account->account_type ?: 'unknown' }}</p>
                    @if($account->html_url)
                        <p><a href="{{ $account->html_url }}" rel="noreferrer">Open on GitHub</a></p>
                    @endif
                </div>
            </div>
            <div class="detail-toolbar" data-account-id="{{ $account->id }}">
                @include('public.partials.follow-account', ['account' => $account])
            </div>
        </div>
        @include('public.partials.info-tip', [
            'label' => 'About follow',
            'text' => 'Follow is stored in this browser and keyed by this account ID. GitHub login is not required.',
        ])
        @if(! empty($directory['tags']))
            <p class="account-tags">
                @foreach($directory['tags'] as $tag)
                    <span class="topic-badge">{{ $tag['label'] }}</span>
                @endforeach
            </p>
        @endif
        <div class="surface-head">
            <h2>Identity classification</h2>
            @include('public.partials.info-tip', [
                'label' => 'About identity classification',
                'text' => $directory['classification']['explanation'] ?? 'XR Radar keeps GitHub account type separate from its own classification. GitHub User is not proof of a personal or human identity. Unknown is used when stored evidence is insufficient. AI usage is not inferred from username, code style, commit volume, or activity frequency.',
            ])
        </div>
        <dl class="metrics metrics-compact">
            <div class="metric"><span>Classification</span><strong>{{ $directory['classification']['label'] ?? 'Unknown' }}</strong></div>
            <div class="metric"><span>GitHub type</span><strong>{{ $account->account_type ?: 'Unknown' }}</strong></div>
            <div class="metric"><span>Owned repositories</span><strong>{{ $participation['owned_repositories'] ?? '—' }}</strong></div>
            <div class="metric"><span>Observed commits</span><strong>{{ $participation['observed_commit_count'] ?? '—' }}</strong></div>
            <div class="metric"><span>Projects contributed to</span><strong>{{ $participation['projects_contributed_to'] ?? $participation['commit_contributions'] ?? '—' }}</strong></div>
        </dl>
        <details class="diag-details">
            <summary>Classification details</summary>
            <dl class="metric-list">
                <div><dt>XR Radar classification</dt><dd>{{ $directory['classification']['label'] ?? 'Unknown' }}</dd></div>
                <div><dt>GitHub account type</dt><dd>{{ $account->account_type ?: 'Unknown' }}</dd></div>
                <div><dt>Source</dt><dd>{{ $directory['classification']['source'] ?? 'insufficient_evidence' }}</dd></div>
                <div><dt>Confidence</dt><dd>{{ $directory['classification']['confidence'] ?? 'low' }}</dd></div>
                <div><dt>Last verification</dt><dd>{{ ! empty($directory['classification']['verified_at']) ? radar_date($directory['classification']['verified_at']) : 'Unknown' }}</dd></div>
                <div><dt>Durable ID</dt><dd>{{ $account->external_id }}</dd></div>
            </dl>
            <p class="hint">{{ $directory['classification']['evidence'] ?? 'No classification evidence is stored.' }}</p>
        </details>
        @if(! empty($directory['classification']['activity_tags']))
            <p class="account-tags">
                @foreach($directory['classification']['activity_tags'] as $tag)
                    <span class="topic-badge">{{ $tag['label'] }}</span>
                @endforeach
            </p>
        @endif
        @if(($account->activityEvidence ?? collect())->isNotEmpty())
            <div class="table-wrap">
                <table>
                    <caption>Stored commit-level activity evidence</caption>
                    <thead><tr><th>Kind</th><th>Source</th><th>Evidence</th><th>Commit</th><th>Observed</th></tr></thead>
                    <tbody>
                    @foreach($account->activityEvidence as $row)
                        <tr>
                            <td>{{ $row->kind === 'ai_assisted' ? 'AI-assisted development' : 'Automated contributions' }}</td>
                            <td>{{ $row->source }}</td>
                            <td>{{ $row->evidence }}</td>
                            <td>{{ $row->commit_sha ?: '—' }}</td>
                            <td>{{ radar_date($row->observed_at) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @include('public.partials.section-nav', [
        'label' => 'Account sections',
        'items' => [
            ['label' => 'Overview', 'href' => '#overview', 'current' => true],
            ['label' => 'Projects', 'href' => '#projects'],
            ['label' => 'Participation', 'href' => '#participation'],
            ['label' => 'Developer network', 'href' => '#network'],
            ['label' => 'Contributions', 'href' => '#contributions'],
        ],
    ])

    <section class="panel" id="projects">
        <div class="surface-head">
            <h2>Owned repositories</h2>
            @include('public.partials.info-tip', [
                'label' => 'About owned repositories',
                'text' => 'These are publicly visible catalog repositories whose current owner is this account. A rename keeps the same account ID. Hidden, private, and unrecognized-license projects stay unpublished. Original creator stays unknown unless it can be established from public data.',
            ])
        </div>
        <ul class="release-list" data-bounded-list>
            @forelse($owned as $project)
                <li>
                    <span class="project-name-row">
                        <a href="{{ route('project', $project->id) }}">{{ $project->full_name }}</a>
                        @include('public.partials.compare-toggle', ['project' => $project])
                    </span>
                    <span>{{ $project->description }}</span>
                </li>
            @empty
                <li class="empty">No publicly visible owned repositories are stored for this account.</li>
            @endforelse
        </ul>
    </section>

    <section class="panel" id="contributions">
        <div class="surface-head">
            <h2>Commit contributions</h2>
            @include('public.partials.info-tip', [
                'label' => 'About commit contributions',
                'text' => ($maintainers_note ?? 'This view lists repository ownership and commit contributions only. It is not a quality score.').' This list shows stored commit counts on publicly visible catalog projects. Total observed commits and the number of projects contributed to are different figures. GitHub contributor statistics can be a few hours old. Counts are participation signals, not a quality score. /api/v1/accounts/{id} returns the same visible projects.',
            ])
        </div>
        <div class="table-wrap bounded-scroll">
        <table class="sortable-table" data-bounded-table>
            <caption>Latest stored commit contributions</caption>
            <thead><tr>
                <th data-sort-type="text">Project</th>
                <th data-sort-type="number">Commits</th>
                <th data-sort-type="date">Observed</th>
            </tr></thead>
            <tbody>
            @forelse($contributed as $row)
                <tr>
                    <td>
                        <span class="project-name-row">
                            <a href="{{ route('project', $row->project_id) }}">{{ $row->project?->full_name }}</a>
                            @if($row->project)
                                @include('public.partials.compare-toggle', ['project' => $row->project])
                            @endif
                        </span>
                    </td>
                    <td class="tabular" data-sort-value="{{ $row->contributions }}">{{ $row->contributions }}</td>
                    <td data-sort-value="{{ $row->observed_on->toDateString() }}">{{ radar_date($row->observed_on) }}</td>
                </tr>
            @empty
                <tr><td colspan="3">No publicly visible commit contributions are stored for this account.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Repository graph</h2>
            @include('public.partials.info-tip', [
                'label' => 'About the repository graph',
                'text' => 'This table lists publicly visible owned repositories and stored commit contributions. Shared owners and commit contributors stay labeled separately. Hidden, private, and unrecognized-license projects never appear. It is not a follower graph. /api/v1/accounts/{id}/repositories returns the same rows.',
            ])
        </div>
        <div class="table-wrap bounded-scroll">
        <table class="sortable-table" data-bounded-table>
            <caption>Owned repositories and commit contributions</caption>
            <thead><tr>
                <th data-sort-type="text">Project</th>
                <th data-sort-type="text">Relationship</th>
                <th data-sort-type="number">Commits</th>
            </tr></thead>
            <tbody>
            @forelse($repositoryGraph['repositories'] as $row)
                <tr>
                    <td>
                        <span class="project-name-row">
                            <a href="{{ route('project', $row['project_id']) }}">{{ $row['full_name'] }}</a>
                            @include('public.partials.compare-toggle', ['projectId' => $row['project_id'], 'fullName' => $row['full_name'], 'name' => $row['full_name']])
                        </span>
                    </td>
                    <td>{{ $row['role_label'] }}</td>
                    <td class="tabular" data-sort-value="{{ $row['contributions'] ?? '' }}">{{ $row['contributions'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="3">No publicly visible repositories are stored for this account.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
        {{ $repositoryGraph['repositories']->onEachSide(1)->links('public.pagination') }}
    </section>

    <section class="panel" id="participation">
        <div class="surface-head">
            <h2>Participation</h2>
            @include('public.partials.info-tip', [
                'label' => 'About participation',
                'text' => 'These counters come from stored roles: ownership, observed commits, distinct projects contributed to, issue reports, bug reports, issue closes, pull request authorship, sampled reviews, and merges. Missing coverage stays blank rather than zero. Uncollected activity is not inactivity. This is not a quality ranking. /api/v1/accounts/{id}/participation returns the same counters.',
            ])
        </div>
        <p class="hint">{{ $participation['coverage_note'] }}</p>
        @if(!empty($participation['partial_coverage']))
            <p class="hint">Partial coverage: blank counters mean this account’s repositories have not been collected for that signal. A stored zero appears only after coverage exists. Sampled or capped history stays labeled.</p>
        @endif
        <dl class="facts">
            <div><dt>Owned repositories</dt><dd>{{ $participation['owned_repositories'] ?? '—' }}</dd></div>
            <div><dt>Observed commits</dt><dd>{{ $participation['observed_commit_count'] ?? '—' }}</dd></div>
            <div><dt>Projects contributed to</dt><dd>{{ $participation['projects_contributed_to'] ?? $participation['commit_contributions'] ?? '—' }}</dd></div>
            <div><dt>Issues reported</dt><dd>{{ $participation['issues_reported'] ?? '—' }}</dd></div>
            <div><dt>Bugs reported</dt><dd>{{ $participation['bugs_reported'] ?? '—' }}</dd></div>
            <div><dt>Issues closed</dt><dd>{{ $participation['issues_closed'] ?? '—' }}</dd></div>
            <div><dt>Pull requests opened</dt><dd>{{ $participation['pull_requests_opened'] ?? '—' }}</dd></div>
            <div><dt>Reviews submitted</dt><dd>{{ $participation['reviews_submitted'] ?? '—' }}</dd></div>
            <div><dt>Pull requests merged</dt><dd>{{ $participation['pull_requests_merged'] ?? '—' }}</dd></div>
        </dl>
    </section>

    <section class="panel developer-network" id="network" data-relationship-graph data-network-endpoint="{{ route('account.network', $account->id) }}" data-account-id="{{ $account->id }}">
        <div class="surface-head">
            <h2>Developer network</h2>
            @include('public.partials.info-tip', [
                'label' => 'About the developer network',
                'text' => 'The graph places this account at the center and draws stored neighbors from shared repository contributions, relative commit participation, shared issue and pull request activity, review interactions, and common XR topics. Default view shows up to six strongest direct connections and up to six second-degree connections chosen from stored evidence. Weights are normalized so large repositories, automated accounts, and overall popularity do not dominate. These are observed ecosystem relationships, not friendships or confirmed collaboration. Rendering uses stored catalog data only. Hover or select an edge to see relationship types, scoring breakdown, shared repositories, contribution counts, issue, pull request, and review interactions, and coverage limitations.',
            ])
        </div>
        @if(($relationshipGraph['shown'] ?? 0) === 0)
            <p class="status-compact">{{ $relationshipGraph['note'] }}</p>
        @endif
        <div class="network-modes" role="tablist" aria-label="Graph viewing modes">
            <button type="button" role="tab" data-network-mode="projects" aria-selected="true">Projects</button>
            <button type="button" role="tab" data-network-mode="network" aria-selected="false">Network</button>
            <button type="button" role="tab" data-network-mode="interactions" aria-selected="false">Interactions</button>
        </div>
        <p class="hint" data-network-counts>Showing {{ $relationshipGraph['shown'] }} of {{ $relationshipGraph['available_direct'] ?? $relationshipGraph['total_candidates'] }} direct connections and {{ $relationshipGraph['shown_secondary'] ?? 0 }} of {{ $relationshipGraph['available_secondary'] ?? 0 }} second-degree connections.</p>
        <p class="hint" data-network-coverage>{{ $relationshipGraph['coverage_note'] ?? 'Stored coverage is labeled on each relationship. Missing history is not treated as inactivity.' }}</p>
        <form class="network-filters" data-network-filters method="get" action="{{ route('account', $account->id) }}">
            @if($relationshipGraph['expanded'])
                <input type="hidden" name="graph" value="expanded">
            @endif
            @if($relationshipGraph['include_automation'])
                <input type="hidden" name="automation" value="1">
            @endif
            <div class="network-chip-row" role="group" aria-label="Relationship types">
                @foreach($relationshipGraph['available_types'] ?? [] as $type)
                    <label class="network-chip" style="--chip: {{ $type['color'] }}">
                        <input type="checkbox" name="rel[]" value="{{ $type['key'] }}" @checked(in_array($type['key'], $relationshipGraph['filters']['types'] ?? [], true) || ($relationshipGraph['filters']['types'] ?? []) === [])>
                        <span>{{ $type['label'] }}</span>
                        <small>{{ $type['association'] === 'direct' ? 'Direct' : 'Inferred' }}</small>
                    </label>
                @endforeach
            </div>
            <div class="network-legend" aria-label="Relationship legend">
                @foreach($relationshipGraph['available_types'] ?? [] as $type)
                    <span class="network-legend-item"><i style="background: {{ $type['color'] }}"></i>{{ $type['label'] }} · {{ $type['association'] }}</span>
                @endforeach
            </div>
            <div class="network-filter-fields">
                <label>Minimum strength
                    <input type="range" name="min_score" min="0" max="1" step="0.05" value="{{ $relationshipGraph['filters']['min_score'] ?? 0 }}">
                </label>
                <label>Exploration
                    <select name="degree">
                        <option value="2" @selected(($relationshipGraph['filters']['degree'] ?? 2) === 2)>First and second degree</option>
                        <option value="1" @selected(($relationshipGraph['filters']['degree'] ?? 2) === 1)>First degree only</option>
                    </select>
                </label>
                <label>Repository
                    <input type="text" name="repository" value="{{ $relationshipGraph['filters']['repository'] ?? '' }}" maxlength="120" placeholder="owner/repo">
                </label>
                <label>Topic or language
                    <input type="text" name="topic" value="{{ $relationshipGraph['filters']['topic'] ?? '' }}" maxlength="50">
                </label>
                <label>From
                    <input type="date" name="from" value="{{ $relationshipGraph['filters']['from'] ?? '' }}">
                </label>
                <label>To
                    <input type="date" name="to" value="{{ $relationshipGraph['filters']['to'] ?? '' }}">
                </label>
                <button type="submit">Apply filters</button>
                <button type="button" data-network-filter-reset>Reset filters</button>
            </div>
        </form>
        <p>
            @if(! $relationshipGraph['expanded'])
                <a href="{{ route('account', ['id' => $account->id, 'graph' => 'expanded', 'automation' => $relationshipGraph['include_automation'] ? '1' : null]) }}">Show more connections</a>
            @else
                <a href="{{ route('account', $account->id) }}">Show strongest connections</a>
            @endif
            ·
            @if($relationshipGraph['include_automation'])
                <a href="{{ route('account', ['id' => $account->id, 'graph' => $relationshipGraph['expanded'] ? 'expanded' : null]) }}">Hide automation</a>
            @else
                <a href="{{ route('account', ['id' => $account->id, 'graph' => $relationshipGraph['expanded'] ? 'expanded' : null, 'automation' => '1']) }}">Include automation</a>
            @endif
        </p>
        <div class="network-graph" data-network-graph>
            <div class="network-toolbar">
                <button type="button" data-network-zoom-in>Zoom in</button>
                <button type="button" data-network-zoom-out>Zoom out</button>
                <button type="button" data-network-reset>Reset</button>
                <button type="button" data-network-fullscreen>Fullscreen</button>
                <button type="button" data-network-toggle-secondary>Hide second-degree</button>
            </div>
            <svg class="network-canvas" data-network-canvas role="img" aria-label="Force-directed graph of observed developer connections" tabindex="0"></svg>
            <div class="network-tooltip" data-network-tooltip hidden></div>
            <aside class="network-panel" data-network-panel hidden>
                <button type="button" data-network-panel-close>Close</button>
                <h3 data-network-panel-login></h3>
                <p data-network-panel-meta></p>
                <p><a data-network-panel-profile href="#">Open profile</a> · <a data-network-panel-recenter href="#">Recenter network</a></p>
                <p data-network-panel-repo hidden>
                    <button type="button" data-network-expand-repo>Expand contributors</button>
                    <button type="button" data-network-collapse-repo hidden>Collapse cluster</button>
                </p>
            </aside>
        </div>
        <p class="visually-hidden" data-relationship-evidence></p>
        <div class="network-evidence" data-network-evidence hidden></div>
        <details class="network-table">
            <summary>View all connections</summary>
            <div class="table-wrap bounded-scroll">
                <table data-bounded-table>
                    <caption>Accessible relationship list</caption>
                    <thead>
                        <tr>
                            <th>Account</th>
                            <th>Kind</th>
                            <th>Score</th>
                            <th>Shared repositories</th>
                            <th>Issues</th>
                            <th>Pull requests</th>
                            <th>Reviews</th>
                            <th>Evidence</th>
                        </tr>
                    </thead>
                    <tbody data-network-table-body>
                    @forelse($relationshipGraph['edges'] as $edge)
                        <tr>
                            <td><a href="{{ $edge['href'] }}">{{ $edge['login'] }}</a></td>
                            <td>{{ $edge['kind_label'] }}</td>
                            <td class="tabular">{{ $edge['score'] }}</td>
                            <td class="tabular">{{ $edge['shared_repository_count'] }}</td>
                            <td class="tabular">{{ $edge['issue_interactions'] }}</td>
                            <td class="tabular">{{ $edge['pull_interactions'] }}</td>
                            <td class="tabular">{{ $edge['review_interactions'] }}</td>
                            <td>
                                @foreach($edge['shared_repositories'] as $shared)
                                    {{ $shared['full_name'] }}
                                    ({{ $shared['center_commits'] ?? '—' }} / {{ $shared['neighbor_commits'] }} commits,
                                    {{ $shared['coverage'] }})@if(! $loop->last); @endif
                                @endforeach
                                @if($edge['shared_topics'])
                                    · topics {{ implode(', ', $edge['shared_topics']) }}
                                @endif
                                @if($edge['limitations'])
                                    · {{ implode(' ', $edge['limitations']) }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8">No stored neighbors are available yet.</td></tr>
                    @endforelse
                    @foreach($relationshipGraph['secondary'] ?? [] as $node)
                        <tr>
                            <td><a href="{{ $node['href'] }}">{{ $node['login'] }}</a></td>
                            <td colspan="7">Second-degree connection from stored evidence.</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    </section>
@endsection

@push('scripts')
<script type="application/json" id="relationship-data">@json($relationshipGraph)</script>
@endpush
