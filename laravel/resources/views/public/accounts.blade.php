@extends('layouts.public')
@section('title', 'XR Radar — Accounts')
@section('content')
    <section class="hero compact">
        <h1>Accounts</h1>
        <p class="lede">Developers, organizations, and automation observed on publicly visible catalog projects. Default order uses stored participation, not alphabetical login. Filters stay in the URL.</p>
    </section>

    <div class="surface-head">
        <h2>Filters</h2>
        @include('public.partials.info-tip', [
            'label' => 'About account filters',
            'text' => 'Search matches login, account type, and publicly visible owned project names without regard to letter case. Kind separates human accounts, organizations, and automation. Participation tags come from stored roles. Sort and pagination run on the server across the eligible catalog. Missing coverage stays blank. Automation is not ranked as a human developer.',
        ])
    </div>
    <form class="filters" method="get" action="{{ route('accounts') }}">
        <label>Search <input type="search" name="q" value="{{ $filters['q'] ?? '' }}"></label>
        <label>Kind
            <select name="kind">
                <option value="">Any</option>
                <option value="human" @selected(($filters['kind'] ?? $filters['type'] ?? '') === 'human' || ($filters['type'] ?? '') === 'user')>Human</option>
                <option value="organization" @selected(($filters['kind'] ?? $filters['type'] ?? '') === 'organization')>Organization</option>
                <option value="automation" @selected(($filters['kind'] ?? $filters['type'] ?? '') === 'automation' || ($filters['type'] ?? '') === 'bot')>Automation</option>
            </select>
        </label>
        <label>Tag
            <select name="tag">
                <option value="">Any</option>
                <option value="project_owner" @selected(($filters['tag'] ?? '') === 'project_owner')>Project owner</option>
                <option value="core_contributor" @selected(($filters['tag'] ?? '') === 'core_contributor')>Core contributor</option>
                <option value="cross_project_contributor" @selected(($filters['tag'] ?? '') === 'cross_project_contributor')>Cross-project contributor</option>
                <option value="bug_reporter" @selected(($filters['tag'] ?? '') === 'bug_reporter')>Bug reporter</option>
                <option value="reviewer" @selected(($filters['tag'] ?? '') === 'reviewer')>Reviewer</option>
                <option value="maintainer" @selected(($filters['tag'] ?? '') === 'maintainer')>Maintainer</option>
                <option value="high_activity" @selected(($filters['tag'] ?? '') === 'high_activity')>High activity</option>
            </select>
        </label>
        <label>Sort
            <select name="sort">
                <option value="participation" @selected(($filters['sort'] ?? 'participation') === 'participation')>Observed participation</option>
                <option value="commits" @selected(($filters['sort'] ?? '') === 'commits')>Observed commits</option>
                <option value="projects" @selected(($filters['sort'] ?? '') === 'projects')>Projects contributed to</option>
                <option value="owned" @selected(($filters['sort'] ?? '') === 'owned')>Projects owned</option>
                <option value="issues" @selected(($filters['sort'] ?? '') === 'issues')>Issues reported</option>
                <option value="bugs" @selected(($filters['sort'] ?? '') === 'bugs')>Bugs reported</option>
                <option value="closed" @selected(($filters['sort'] ?? '') === 'closed')>Issues closed</option>
                <option value="pulls" @selected(($filters['sort'] ?? '') === 'pulls')>Pull requests authored</option>
                <option value="merged" @selected(($filters['sort'] ?? '') === 'merged')>Pull requests merged</option>
                <option value="reviews" @selected(($filters['sort'] ?? '') === 'reviews')>Reviews submitted</option>
                <option value="recent" @selected(($filters['sort'] ?? '') === 'recent')>Recent activity</option>
                <option value="login" @selected(($filters['sort'] ?? '') === 'login')>Username</option>
            </select>
        </label>
        <button type="submit">Apply</button>
    </form>

    @if($accounts->isEmpty())
        <p class="empty">No accounts match these filters. Clear a filter or wait until a visible project stores an owner or contributor account.</p>
    @else
        <div class="surface-head">
            <h2>Community participation</h2>
            @include('public.partials.info-tip', [
                'label' => 'About the account directory',
                'text' => 'Each row is a durable GitHub account ID. Observed commits are the latest stored contribution counts. Projects contributed to is a distinct repository count. Those two figures are not interchangeable. Missing coverage stays blank rather than zero. Sampled or capped history is labeled. Tags describe stored roles, not developer quality. Uncollected activity is not treated as inactivity. /api/v1/accounts uses the same publication policy.',
            ])
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Account</th>
                        <th>Kind</th>
                        <th>Commits</th>
                        <th>Projects</th>
                        <th>Owned</th>
                        <th>Issues</th>
                        <th>Bugs</th>
                        <th>Closed</th>
                        <th>PRs</th>
                        <th>Merged</th>
                        <th>Reviews</th>
                        <th>Recent</th>
                        <th>Tags</th>
                        <th>Coverage</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($accounts as $row)
                    @php $account = $row['account']; @endphp
                    <tr>
                        <td>
                            <span class="account-identity">
                                @if($account->avatar_url)
                                    <img src="{{ $account->avatar_url }}" alt="" width="28" height="28">
                                @endif
                                <a href="{{ route('account', $account->id) }}">{{ $account->login }}</a>
                            </span>
                        </td>
                        <td>{{ $row['kind_label'] }}</td>
                        <td class="tabular">{{ $row['observed_commit_count'] ?? '—' }}</td>
                        <td class="tabular">{{ $row['projects_contributed_to'] ?? '—' }}</td>
                        <td class="tabular">{{ $row['owned_repositories'] ?? '—' }}</td>
                        <td class="tabular">{{ $row['issues_reported'] ?? '—' }}</td>
                        <td class="tabular">{{ $row['bugs_reported'] ?? '—' }}</td>
                        <td class="tabular">{{ $row['issues_closed'] ?? '—' }}</td>
                        <td class="tabular">{{ $row['pull_requests_authored'] ?? '—' }}</td>
                        <td class="tabular">{{ $row['pull_requests_merged'] ?? '—' }}</td>
                        <td class="tabular">{{ $row['reviews_submitted'] ?? '—' }}</td>
                        <td>{{ $row['last_observed_activity'] ? radar_date($row['last_observed_activity']) : '—' }}</td>
                        <td>
                            @forelse($row['tags'] as $tag)
                                <span class="topic-badge">{{ $tag['label'] }}</span>
                            @empty
                                —
                            @endforelse
                        </td>
                        <td>{{ $row['coverage_label'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $accounts->onEachSide(1)->links('public.pagination') }}
    @endif
@endsection
