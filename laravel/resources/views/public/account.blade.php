@extends('layouts.public')
@section('title', $account->login.' — XR Radar')
@section('content')
    <p class="eyebrow"><a href="{{ route('accounts') }}">Accounts</a></p>
    <section class="hero compact">
        <div class="account-hero">
            @if($account->avatar_url)
                <img class="account-avatar" src="{{ $account->avatar_url }}" alt="" width="64" height="64">
            @endif
            <div>
                <h1>{{ $account->login }}</h1>
                <p class="lede">{{ $directory['kind_label'] ?? ($account->account_type ?: 'GitHub account') }} · durable ID {{ $account->external_id }}</p>
            </div>
        </div>
        @if($account->html_url)
            <p><a href="{{ $account->html_url }}" rel="noreferrer">Open on GitHub</a></p>
        @endif
        @include('public.partials.follow-account', ['account' => $account])
        <p class="hint">Follow is stored in this browser and keyed by this account ID. GitHub login is not required.</p>
        @if(! empty($directory['tags']))
            <p class="account-tags">
                @foreach($directory['tags'] as $tag)
                    <span class="topic-badge">{{ $tag['label'] }}</span>
                @endforeach
            </p>
        @endif
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Owned repositories</h2>
            @include('public.partials.info-tip', [
                'label' => 'About owned repositories',
                'text' => 'These are publicly visible catalog repositories whose current owner is this account. A rename keeps the same account ID. Hidden, private, and unrecognized-license projects stay unpublished. Original creator stays unknown unless it can be established from public data.',
            ])
        </div>
        <ul class="release-list">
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

    <section class="panel">
        <div class="surface-head">
            <h2>Commit contributions</h2>
            @include('public.partials.info-tip', [
                'label' => 'About commit contributions',
                'text' => 'This list shows stored commit counts on publicly visible catalog projects. Total observed commits and the number of projects contributed to are different figures. GitHub contributor statistics can be a few hours old. Counts are participation signals, not a quality score. /api/v1/accounts/{id} returns the same visible projects.',
            ])
        </div>
        <p class="hint">{{ $maintainers_note }} GitHub contributor statistics can be a few hours old.</p>
        <div class="table-wrap">
        <table class="sortable-table">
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
        <p class="hint">{{ $repositoryGraph['sample_note'] }}</p>
        <div class="table-wrap">
        <table class="sortable-table">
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

    <section class="panel">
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

    <section class="panel" data-relationship-graph>
        <div class="surface-head">
            <h2>Observed relationships</h2>
            @include('public.partials.info-tip', [
                'label' => 'About observed relationships',
                'text' => 'The graph places this account at the center and draws stored neighbors from shared repository contributions, relative commit participation, shared issue and pull request activity, review interactions, and common XR topics. Weights are normalized so large repositories and automated accounts do not dominate. These are observed ecosystem relationships, not friendships or confirmed collaboration. Rendering uses stored catalog data only.',
            ])
        </div>
        <p class="hint">{{ $relationshipGraph['note'] }}</p>
        <p class="hint">Showing {{ $relationshipGraph['shown'] }} of {{ $relationshipGraph['total_candidates'] }} stored neighbors.</p>
        <p>
            @if(! $relationshipGraph['expanded'])
                <a href="{{ route('account', ['id' => $account->id, 'graph' => 'expanded', 'automation' => $relationshipGraph['include_automation'] ? '1' : null]) }}">Show more neighbors</a>
            @else
                <a href="{{ route('account', $account->id) }}">Show strongest neighbors</a>
            @endif
            ·
            @if($relationshipGraph['include_automation'])
                <a href="{{ route('account', ['id' => $account->id, 'graph' => $relationshipGraph['expanded'] ? 'expanded' : null]) }}">Hide automation</a>
            @else
                <a href="{{ route('account', ['id' => $account->id, 'graph' => $relationshipGraph['expanded'] ? 'expanded' : null, 'automation' => '1']) }}">Include automation</a>
            @endif
        </p>
        <canvas id="relationship-canvas" width="720" height="420" aria-label="Force-directed graph of observed account relationships"></canvas>
        <p class="hint" data-relationship-evidence>Hover or select an edge to see shared repositories, contribution counts, interaction types, and coverage limitations.</p>
        <div class="table-wrap">
            <table>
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
                <tbody>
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
                </tbody>
            </table>
        </div>
    </section>
@endsection

@push('scripts')
<script type="application/json" id="relationship-data">@json($relationshipGraph)</script>
@endpush
