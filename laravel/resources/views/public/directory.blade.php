@extends('layouts.public')
@section('title', 'XR Radar — Directory')
@section('content')
    <section class="hero compact">
        <h1>Directory</h1>
        <p class="lede">Search public projects with a recognized SPDX license.</p>
    </section>

    <div class="surface-head">
        <h2>Filters</h2>
        @include('public.partials.info-tip', [
            'label' => 'About directory filters',
            'text' => 'Search matches project name, owner, and description without regard to letter case. Topic, language, and license filters accept typing and keep the choice in the URL. Recently active means a push in the last 30 days. Unknown activity means GitHub reported no push date. Contribution opportunities limits the list to projects with stored open issues labeled good first issue or help wanted. Save this search stores the current URL filters in this browser. Saved searches stay in this browser and restore Directory filters from the URL. Clearing site data deletes the local library. Optional columns keep description, issue counts, freshness, and created date reachable without crowding the default table.',
        ])
    </div>
    <form class="filters" method="get" action="{{ route('directory') }}">
        <label>Search <input type="search" name="q" value="{{ $filters['q'] ?? '' }}"></label>
        @include('public.partials.fuzzy-filter', [
            'name' => 'topic',
            'label' => 'Topic',
            'placeholder' => 'Any topic',
            'value' => $filters['topic'] ?? '',
            'options' => $topicOptions ?? [],
        ])
        @include('public.partials.fuzzy-filter', [
            'name' => 'language',
            'label' => 'Language',
            'placeholder' => 'Any language',
            'value' => $filters['language'] ?? '',
            'options' => $languageOptions ?? [],
        ])
        @include('public.partials.fuzzy-filter', [
            'name' => 'license',
            'label' => 'License',
            'placeholder' => 'Any license',
            'value' => $filters['license'] ?? '',
            'options' => $licenseOptions ?? [],
        ])
        <label>Activity
            <select name="activity">
                <option value="">Any</option>
                <option value="recent" @selected(($filters['activity'] ?? '') === 'recent')>Pushed in 30 days</option>
                <option value="unknown" @selected(($filters['activity'] ?? '') === 'unknown')>Unknown activity</option>
            </select>
        </label>
        <label>Opportunities
            <select name="opportunities">
                <option value="">Any</option>
                <option value="1" @selected(($filters['opportunities'] ?? '') === '1')>Has labeled opportunities</option>
            </select>
        </label>
        <label>Sort
            <select name="sort">
                <option value="first_seen" @selected(($filters['sort'] ?? 'first_seen') === 'first_seen')>First seen</option>
                <option value="name" @selected(($filters['sort'] ?? '') === 'name')>Project name</option>
                <option value="language" @selected(($filters['sort'] ?? '') === 'language')>Language</option>
                <option value="license" @selected(($filters['sort'] ?? '') === 'license')>License</option>
                <option value="pushed" @selected(($filters['sort'] ?? '') === 'pushed')>Latest push</option>
                <option value="stars" @selected(($filters['sort'] ?? '') === 'stars')>Stars</option>
                <option value="forks" @selected(($filters['sort'] ?? '') === 'forks')>Forks</option>
            </select>
        </label>
        @if(! empty($filters['dir']))
            <input type="hidden" name="dir" value="{{ $filters['dir'] }}">
        @endif
        <button type="submit">Apply</button>
        <button type="button" data-save-search>Save this search</button>
    </form>
    <div class="column-selector" data-column-selector="projects">
        <p class="hint">Optional columns</p>
        @foreach([
            'description' => 'Description',
            'issues' => 'Open issues',
            'bugs' => 'Open bugs',
            'freshness' => 'Freshness',
            'created' => 'GitHub created',
        ] as $column => $label)
            <label><input type="checkbox" data-column-toggle="{{ $column }}"> {{ $label }}</label>
        @endforeach
    </div>

    @php
        $activeFilters = [];
        foreach (['q' => 'Search', 'topic' => 'Topic', 'category' => 'Category', 'language' => 'Language', 'license' => 'License', 'activity' => 'Activity', 'opportunities' => 'Opportunities', 'discovered_after' => 'Discovered after'] as $key => $label) {
            if (! empty($filters[$key])) {
                $value = $filters[$key];
                if ($key === 'activity') {
                    $value = $value === 'recent' ? 'Pushed in 30 days' : 'Unknown activity';
                }
                if ($key === 'opportunities') {
                    $value = 'Has labeled opportunities';
                }
                $activeFilters[] = ['key' => $key, 'label' => $label, 'value' => $value];
            }
        }
    @endphp
    @if($activeFilters !== [])
        <div class="filter-pills" aria-label="Active filters">
            @foreach($activeFilters as $pill)
                @php
                    $remaining = collect($filters)->except([$pill['key'], 'page'])->filter(fn ($value) => $value !== null && $value !== '')->all();
                @endphp
                <a class="filter-pill" href="{{ route('directory', $remaining) }}">
                    <span>{{ $pill['label'] }}: {{ $pill['value'] }}</span>
                    <span aria-hidden="true">×</span>
                    <span class="sr-table">Remove {{ $pill['label'] }} filter</span>
                </a>
            @endforeach
        </div>
    @endif

    @if($projects->isEmpty())
        <p class="empty">No projects match these filters. Clear a filter or wait for the next collection run.</p>
    @else
        <div class="surface-head">
            <h2>Projects</h2>
            @include('public.partials.info-tip', [
                'label' => 'About the project table',
                'text' => 'The public list shows recognized SPDX licenses from the observed accepted catalog. Missing or unrecognized licenses stay out of this view. Metadata is fresh only after a successful repository refresh inside the '.config('radar.freshness_hours').'-hour window. Discovery observations do not count as refreshes. Never refreshed is labeled separately from stale. Missing star counts stay blank. Discovery still has remaining gaps. /api/v1/projects uses the same publication policy and language names.',
            ])
        </div>
        <div class="table-wrap desktop-only">
            <table class="project-directory" data-project-directory>
                <thead>
                    <tr>
                        @include('public.partials.sort-header', ['column' => 'name', 'label' => 'Project', 'filters' => $filters])
                        @include('public.partials.sort-header', ['column' => 'language', 'label' => 'Languages', 'filters' => $filters])
                        @include('public.partials.sort-header', ['column' => 'license', 'label' => 'License', 'filters' => $filters])
                        @include('public.partials.sort-header', ['column' => 'stars', 'label' => 'Stars', 'filters' => $filters])
                        @include('public.partials.sort-header', ['column' => 'forks', 'label' => 'Forks', 'filters' => $filters])
                        @include('public.partials.sort-header', ['column' => 'pushed', 'label' => 'Last push', 'filters' => $filters])
                        @include('public.partials.sort-header', ['column' => 'first_seen', 'label' => 'First seen', 'filters' => $filters])
                        <th data-optional-col="description">Description</th>
                        <th data-optional-col="issues">Open issues</th>
                        <th data-optional-col="bugs">Open bugs</th>
                        <th data-optional-col="freshness">Freshness</th>
                        <th data-optional-col="created">GitHub created</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($projects as $project)
                    <tr>
                        <td>
                            <span class="project-name-row">
                                <a href="{{ route('project', $project->id) }}">{{ $project->full_name }}</a>
                                @include('public.partials.compare-toggle', ['project' => $project])
                            </span>
                            @if($project->metadataNeverRefreshed()) <span class="never-refreshed">Never refreshed</span> @elseif($project->metadataIsStale()) <span class="stale">Stale</span> @endif
                            @include('public.partials.topic-badges', ['project' => $project, 'filters' => $filters])
                        </td>
                        <td>@include('public.partials.language-badges', ['project' => $project, 'filters' => $filters])</td>
                        <td>{{ $project->license_spdx }}</td>
                        <td class="tabular">{{ $project->stars ?? '—' }}</td>
                        <td class="tabular">{{ $project->forks ?? '—' }}</td>
                        <td>{{ radar_date($project->pushed_at?->utc(), 'Unknown') }}</td>
                        <td>{{ radar_date($project->first_seen_at?->utc()) }}</td>
                        <td data-optional-col="description">{{ $project->description ?: '—' }}</td>
                        <td class="tabular" data-optional-col="issues">{{ $project->open_issue_count ?? '—' }}</td>
                        <td class="tabular" data-optional-col="bugs">{{ $project->open_bug_count ?? '—' }}</td>
                        <td data-optional-col="freshness" class="{{ $project->metadataNeverRefreshed() ? 'never-refreshed' : ($project->metadataIsStale() ? 'stale' : '') }}">{{ $project->metadataFreshnessLabel() }}</td>
                        <td data-optional-col="created">{{ radar_date($project->github_created_at?->utc()) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-list mobile-only">
            @foreach($projects as $project)
                <article class="project-card">
                    <span class="project-name-row">
                        <a href="{{ route('project', $project->id) }}"><strong>{{ $project->full_name }}</strong></a>
                        @include('public.partials.compare-toggle', ['project' => $project])
                    </span>
                    @if($project->metadataNeverRefreshed()) <span class="never-refreshed">Never refreshed</span> @elseif($project->metadataIsStale()) <span class="stale">Stale</span> @endif
                    <span>{{ $project->description ?: 'No description provided.' }}</span>
                    @include('public.partials.topic-badges', ['project' => $project, 'filters' => $filters])
                    @include('public.partials.language-badges', ['project' => $project, 'filters' => $filters])
                    <small>{{ $project->stars ?? '—' }} stars · {{ $project->forks ?? '—' }} forks · {{ $project->license_spdx }}</small>
                </article>
            @endforeach
        </div>
        {{ $projects->onEachSide(1)->links('public.pagination') }}
    @endif
@endsection
