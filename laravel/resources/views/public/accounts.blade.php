@extends('layouts.public')
@section('title', 'XR Radar — Accounts')
@section('content')
    @php
        $selectedTags = $selectedTags ?? [];
        $kind = $filters['kind'] ?? 'ordinary';
        if ($kind === 'human' || $kind === 'user') {
            $kind = 'ordinary';
        }
        $commonTags = [
            'project_owner' => 'Project owner',
            'core_contributor' => 'Core contributor',
            'cross_project_contributor' => 'Cross-project contributor',
            'maintainer' => 'Maintainer',
            'high_activity' => 'High activity',
            'new_contributor' => 'Recently observed',
        ];
        $tagLabels = $commonTags + [
            'bug_reporter' => 'Bug reporter',
            'reviewer' => 'Reviewer',
            'organization' => 'Organization',
            'bot' => 'Bot',
            'ai_agent' => 'AI agent',
            'automation' => 'Automation',
            'ai_assisted' => 'AI-assisted development',
            'automated_contributions' => 'Automated contributions',
        ];
        $queryBase = collect($filters)->except(['page'])->filter(fn ($value) => $value !== null && $value !== '')->all();
        $tagUrl = function (string $tag) use ($queryBase, $selectedTags) {
            $next = in_array($tag, $selectedTags, true)
                ? array_values(array_diff($selectedTags, [$tag]))
                : [...$selectedTags, $tag];
            $query = $queryBase;
            if ($next === []) {
                unset($query['tag']);
            } else {
                $query['tag'] = implode(',', $next);
            }
            if (in_array('organization', $next, true)) {
                $query['kind'] = 'organization';
            } elseif (in_array('automation', $next, true) || in_array('bot', $next, true)) {
                $query['kind'] = in_array('bot', $next, true) ? 'bot' : 'automation';
            } elseif (in_array('ai_agent', $next, true)) {
                $query['kind'] = 'ai_agent';
            }
            return route('accounts', $query);
        };
        $activeFilters = [];
        if (! empty($filters['q'])) {
            $activeFilters[] = ['key' => 'q', 'label' => 'Search', 'value' => $filters['q']];
        }
        if ($kind && $kind !== 'ordinary') {
            $kindLabels = [
                'any' => 'Any',
                'personal' => 'Personal account',
                'unknown' => 'Unknown',
                'organization' => 'Organization',
                'bot' => 'Bot',
                'ai_agent' => 'AI agent',
                'automation' => 'Bots and AI agents',
            ];
            $activeFilters[] = ['key' => 'kind', 'label' => 'Kind', 'value' => $kindLabels[$kind] ?? $kind];
        }
        foreach ($selectedTags as $tag) {
            $activeFilters[] = ['key' => 'tag:'.$tag, 'label' => 'Tag', 'value' => $tagLabels[$tag] ?? $tag, 'tag' => $tag];
        }
    @endphp
    <section class="hero compact">
        <h1>Accounts</h1>
        <p class="lede">Accounts observed on publicly visible catalog projects. GitHub User is not treated as proof of a personal identity. Organizations, bots, and AI agents stay available through filters. Default order uses stored participation. Filters stay in the URL.</p>
    </section>

    <div class="surface-head">
        <h2>Filters</h2>
        @include('public.partials.info-tip', [
            'label' => 'About account filters',
            'text' => 'Search matches login, account type, and publicly visible owned project names without regard to letter case. The directory defaults to ordinary accounts whose identity is personal or still unknown. Kind separates personal accounts, organizations, bots, AI agents, and unknown identities. GitHub User is stored separately and is not proof of a human identity. Participation tags are clickable filters and can be combined. Sort and pagination run on the server across the eligible catalog. Missing coverage stays blank. Automated accounts are not ranked as personal developers.',
        ])
    </div>
    <form class="filters account-filters" method="get" action="{{ route('accounts') }}">
        <label>Search <input type="search" name="q" value="{{ $filters['q'] ?? '' }}"></label>
        @if($kind !== 'ordinary')
            <input type="hidden" name="kind" value="{{ $kind }}">
        @endif
        @if($selectedTags !== [])
            <input type="hidden" name="tag" value="{{ implode(',', $selectedTags) }}">
        @endif
        @if(! empty($filters['sort']))
            <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
        @endif
        @if(! empty($filters['dir']))
            <input type="hidden" name="dir" value="{{ $filters['dir'] }}">
        @endif
        <button type="submit">Apply</button>
    </form>

    <div class="tag-filter-row" aria-label="Common participation tags">
        @foreach($commonTags as $key => $label)
            <a class="topic-badge {{ in_array($key, $selectedTags, true) ? 'is-active' : '' }}" href="{{ $tagUrl($key) }}">{{ $label }}</a>
        @endforeach
    </div>

    <details class="advanced-filters" @if($kind !== 'ordinary' || array_intersect($selectedTags, ['bug_reporter', 'reviewer', 'organization', 'automation', 'bot', 'ai_agent', 'ai_assisted', 'automated_contributions']) !== []) open @endif>
        <summary>Advanced filters</summary>
        <form class="filters" method="get" action="{{ route('accounts') }}">
            @if(! empty($filters['q']))
                <input type="hidden" name="q" value="{{ $filters['q'] }}">
            @endif
            @if($selectedTags !== [])
                <input type="hidden" name="tag" value="{{ implode(',', $selectedTags) }}">
            @endif
            <label>Kind
                <select name="kind">
                    <option value="ordinary" @selected($kind === 'ordinary')>Ordinary accounts</option>
                    <option value="any" @selected($kind === 'any')>Any</option>
                    <option value="personal" @selected($kind === 'personal')>Personal account</option>
                    <option value="unknown" @selected($kind === 'unknown')>Unknown</option>
                    <option value="organization" @selected($kind === 'organization')>Organization</option>
                    <option value="bot" @selected($kind === 'bot')>Bot</option>
                    <option value="ai_agent" @selected($kind === 'ai_agent')>AI agent</option>
                    <option value="automation" @selected($kind === 'automation')>Bots and AI agents</option>
                </select>
            </label>
            <label>Additional tag
                <select name="extra_tag" data-extra-tag>
                    <option value="">Any</option>
                    <option value="bug_reporter">Bug reporter</option>
                    <option value="reviewer">Reviewer</option>
                    <option value="organization">Organization</option>
                    <option value="bot">Bot</option>
                    <option value="ai_agent">AI agent</option>
                    <option value="automation">Automation</option>
                    <option value="ai_assisted">AI-assisted development</option>
                    <option value="automated_contributions">Automated contributions</option>
                </select>
            </label>
            <button type="submit">Apply advanced filters</button>
        </form>
        <div class="column-selector" data-column-selector>
            <p class="hint">Optional columns</p>
            @foreach([
                'owned' => 'Projects owned',
                'issues' => 'Issues reported',
                'bugs' => 'Bugs reported',
                'closed' => 'Issues closed',
                'pulls' => 'Pull requests authored',
                'reviews' => 'Reviews submitted',
                'kind' => 'Account kind',
                'coverage' => 'Data coverage',
            ] as $column => $label)
                <label><input type="checkbox" data-column-toggle="{{ $column }}"> {{ $label }}</label>
            @endforeach
        </div>
    </details>

    @if($activeFilters !== [])
        <div class="filter-pills" aria-label="Active filters">
            @foreach($activeFilters as $pill)
                @php
                    if (($pill['key'] ?? '') === 'kind') {
                        $remaining = array_merge($queryBase, ['kind' => 'ordinary']);
                    } elseif (str_starts_with($pill['key'], 'tag:')) {
                        $remainingTags = array_values(array_diff($selectedTags, [$pill['tag']]));
                        $remaining = $queryBase;
                        if ($remainingTags === []) {
                            unset($remaining['tag']);
                        } else {
                            $remaining['tag'] = implode(',', $remainingTags);
                        }
                    } else {
                        $remaining = collect($queryBase)->except([$pill['key']])->all();
                    }
                @endphp
                <a class="filter-pill" href="{{ route('accounts', $remaining) }}">
                    <span>{{ $pill['label'] }}: {{ $pill['value'] }}</span>
                    <span aria-hidden="true">×</span>
                    <span class="sr-table">Remove {{ $pill['label'] }} filter</span>
                </a>
            @endforeach
        </div>
    @endif

    @if($accounts->isEmpty())
        <p class="empty">No accounts match these filters. Clear a filter or wait until a visible project stores an owner or contributor account.</p>
    @else
        <div class="surface-head">
            <h2>Community participation</h2>
            @include('public.partials.info-tip', [
                'label' => 'About the account directory',
                'text' => 'Each row is a durable GitHub account ID. Observed commits are the latest stored contribution counts. Projects contributed to is a distinct repository count. Those two figures are not interchangeable. Missing coverage stays blank rather than zero. Sampled or capped history is labeled. Tags describe stored roles, not developer quality. Recently observed means the first stored participation evidence is recent; it does not mean the person is a new developer. Uncollected activity is not treated as inactivity. /api/v1/accounts uses the same publication policy.',
            ])
        </div>
        <div class="table-wrap account-directory-wrap">
            <table class="account-directory" data-account-directory>
                <thead>
                    <tr>
                        @include('public.partials.sort-header', ['column' => 'login', 'label' => 'Account', 'filters' => $filters, 'routeName' => 'accounts', 'defaultSort' => 'participation'])
                        <th>Tags</th>
                        @include('public.partials.sort-header', ['column' => 'commits', 'label' => 'Commits', 'filters' => $filters, 'routeName' => 'accounts', 'defaultSort' => 'participation'])
                        @include('public.partials.sort-header', ['column' => 'projects', 'label' => 'Projects', 'filters' => $filters, 'routeName' => 'accounts', 'defaultSort' => 'participation'])
                        @include('public.partials.sort-header', ['column' => 'merged', 'label' => 'Merged', 'filters' => $filters, 'routeName' => 'accounts', 'defaultSort' => 'participation'])
                        @include('public.partials.sort-header', ['column' => 'recent', 'label' => 'Last activity', 'filters' => $filters, 'routeName' => 'accounts', 'defaultSort' => 'participation', 'extraClass' => 'col-recent'])
                        @include('public.partials.sort-header', ['column' => 'owned', 'label' => 'Owned', 'filters' => $filters, 'routeName' => 'accounts', 'defaultSort' => 'participation', 'optionalCol' => 'owned'])
                        @include('public.partials.sort-header', ['column' => 'issues', 'label' => 'Issues', 'filters' => $filters, 'routeName' => 'accounts', 'defaultSort' => 'participation', 'optionalCol' => 'issues'])
                        @include('public.partials.sort-header', ['column' => 'bugs', 'label' => 'Bugs', 'filters' => $filters, 'routeName' => 'accounts', 'defaultSort' => 'participation', 'optionalCol' => 'bugs'])
                        @include('public.partials.sort-header', ['column' => 'closed', 'label' => 'Closed', 'filters' => $filters, 'routeName' => 'accounts', 'defaultSort' => 'participation', 'optionalCol' => 'closed'])
                        @include('public.partials.sort-header', ['column' => 'pulls', 'label' => 'PRs', 'filters' => $filters, 'routeName' => 'accounts', 'defaultSort' => 'participation', 'optionalCol' => 'pulls'])
                        @include('public.partials.sort-header', ['column' => 'reviews', 'label' => 'Reviews', 'filters' => $filters, 'routeName' => 'accounts', 'defaultSort' => 'participation', 'optionalCol' => 'reviews'])
                        @include('public.partials.sort-header', ['column' => 'kind', 'label' => 'Kind', 'filters' => $filters, 'routeName' => 'accounts', 'defaultSort' => 'participation', 'optionalCol' => 'kind'])
                        <th data-optional-col="coverage">Coverage</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($accounts as $row)
                    @php
                        $account = $row['account'];
                        $tags = $row['tags'];
                        $visibleTags = array_slice($tags, 0, 3);
                        $hiddenTags = array_slice($tags, 3);
                    @endphp
                    <tr>
                        <td data-label="Account">
                            <span class="account-identity">
                                @if($account->avatar_url)
                                    <img src="{{ $account->avatar_url }}" alt="" width="28" height="28">
                                @else
                                    <span class="account-initials" aria-hidden="true">{{ strtoupper(substr($account->login ?: '?', 0, 1)) }}</span>
                                @endif
                                <a href="{{ route('account', $account->id) }}">{{ $account->login }}</a>
                                @foreach($row['classification']['badges'] ?? [] as $badge)
                                    <span class="topic-badge">{{ $badge['label'] }}</span>
                                @endforeach
                            </span>
                        </td>
                        <td data-label="Tags">
                            <span class="account-tag-list">
                                @forelse($visibleTags as $tag)
                                    <a class="topic-badge" href="{{ $tagUrl($tag['key']) }}">{{ $tag['label'] }}</a>
                                @empty
                                    —
                                @endforelse
                                @if($hiddenTags !== [])
                                    <button type="button" class="tag-more" data-tag-more aria-expanded="false">+{{ count($hiddenTags) }}</button>
                                    <span class="tag-more-list" hidden>
                                        @foreach($hiddenTags as $tag)
                                            <a class="topic-badge" href="{{ $tagUrl($tag['key']) }}">{{ $tag['label'] }}</a>
                                        @endforeach
                                    </span>
                                @endif
                            </span>
                        </td>
                        <td class="tabular" data-label="Commits" data-metric>{{ $row['observed_commit_count'] ?? '—' }}</td>
                        <td class="tabular" data-label="Projects" data-metric>{{ $row['projects_contributed_to'] ?? '—' }}</td>
                        <td class="tabular" data-label="Merged" data-metric>{{ $row['pull_requests_merged'] ?? '—' }}</td>
                        <td class="col-recent" data-label="Last activity" data-metric>{{ $row['last_observed_activity'] ? radar_date($row['last_observed_activity']) : '—' }}</td>
                        <td class="tabular" data-optional-col="owned" data-label="Owned" data-metric>{{ $row['owned_repositories'] ?? '—' }}</td>
                        <td class="tabular" data-optional-col="issues" data-label="Issues" data-metric>{{ $row['issues_reported'] ?? '—' }}</td>
                        <td class="tabular" data-optional-col="bugs" data-label="Bugs" data-metric>{{ $row['bugs_reported'] ?? '—' }}</td>
                        <td class="tabular" data-optional-col="closed" data-label="Closed" data-metric>{{ $row['issues_closed'] ?? '—' }}</td>
                        <td class="tabular" data-optional-col="pulls" data-label="PRs" data-metric>{{ $row['pull_requests_authored'] ?? '—' }}</td>
                        <td class="tabular" data-optional-col="reviews" data-label="Reviews" data-metric>{{ $row['reviews_submitted'] ?? '—' }}</td>
                        <td data-optional-col="kind" data-label="Kind" data-metric>{{ $row['kind_label'] }}</td>
                        <td data-optional-col="coverage" data-label="Coverage" data-metric>
                            <span class="coverage-badge" title="{{ $row['coverage_label'] }}">{{ $row['coverage_label'] }}</span>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $accounts->onEachSide(1)->links('public.pagination') }}
    @endif
@endsection
