@extends('layouts.public')
@section('title', 'XR Radar — Analytics')
@section('content')
    <section class="hero compact">
        <h1>Analytics</h1>
        <p class="lede">Counts use the public catalog only. A project can contribute to more than one language. Language lists come from GitHub’s languages API after a successful fetch; until then the stored primary language is used.</p>
    </section>

    <div class="surface-head">
        <h2>Coverage</h2>
        @include('public.partials.info-tip', [
            'label' => 'About aggregation coverage',
            'text' => 'These counts use the public catalog only. Language breakdowns are projects with a stored GitHub language byte list. Until that list is collected, tables fall back to the stored primary language. Dated language and category series use stored daily observations and leave missing days as gaps. The same figures are available at /api/v1/aggregations, /api/v1/aggregations/languages, and /api/v1/aggregations/categories.',
        ])
    </div>
    <section class="metrics" aria-label="Aggregation coverage">
        <div class="metric"><span>Visible projects</span><strong>{{ number_format($visible_projects) }}</strong></div>
        <div class="metric"><span>Language breakdowns</span><strong>{{ number_format($languages_with_breakdown) }}</strong></div>
        <div class="metric"><span>Languages observed</span><strong>{{ number_format(count($languages)) }}</strong></div>
        <div class="metric"><span>Licenses observed</span><strong>{{ number_format(count($licenses)) }}</strong></div>
    </section>

    <div class="grid-2">
        <section class="panel">
            <div class="surface-head">
                <h2>Most-used languages</h2>
                @include('public.partials.info-tip', [
                    'label' => 'About most-used languages',
                    'text' => 'A project is counted once for each language GitHub reported for it. Stars and forks are summed across those projects. These tables describe the observed catalog, not every XR repository on GitHub.',
                ])
            </div>
            <p class="hint">A project is counted once for each language GitHub reported for it.</p>
            <div class="table-wrap agg-scroll">
                <table class="sortable-table">
                    <thead><tr>
                        <th data-sort-type="text">Language</th>
                        <th data-sort-type="number">Projects</th>
                        <th data-sort-type="number">Stars</th>
                        <th data-sort-type="number">Forks</th>
                    </tr></thead>
                    <tbody>
                    @forelse($languages as $row)
                        <tr>
                            <td data-sort-value="{{ $row['name'] }}"><a class="language-badge" href="{{ route('directory', ['language' => $row['name']]) }}">{{ $row['name'] }}</a></td>
                            <td class="tabular" data-sort-value="{{ $row['projects'] }}">{{ $row['projects'] }}</td>
                            <td class="tabular" data-sort-value="{{ $row['stars'] ?? '' }}">{{ $row['stars'] ?? '—' }}</td>
                            <td class="tabular" data-sort-value="{{ $row['forks'] ?? '' }}">{{ $row['forks'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No language data yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <section class="panel">
            <div class="surface-head">
                <h2>Most common licenses</h2>
                @include('public.partials.info-tip', [
                    'label' => 'About most common licenses',
                    'text' => 'A project is counted once for its recognized SPDX license. Missing or unrecognized licenses are not listed here.',
                ])
            </div>
            <p class="hint">A project is counted once for its recognized SPDX license.</p>
            <div class="table-wrap agg-scroll">
                <table class="sortable-table">
                    <thead><tr>
                        <th data-sort-type="text">License</th>
                        <th data-sort-type="number">Projects</th>
                        <th data-sort-type="number">Stars</th>
                        <th data-sort-type="number">Forks</th>
                    </tr></thead>
                    <tbody>
                    @forelse($licenses as $row)
                        <tr>
                            <td data-sort-value="{{ $row['name'] }}"><a href="{{ route('directory', ['license' => $row['name']]) }}">{{ $row['name'] }}</a></td>
                            <td class="tabular" data-sort-value="{{ $row['projects'] }}">{{ $row['projects'] }}</td>
                            <td class="tabular" data-sort-value="{{ $row['stars'] ?? '' }}">{{ $row['stars'] ?? '—' }}</td>
                            <td class="tabular" data-sort-value="{{ $row['forks'] ?? '' }}">{{ $row['forks'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No license data yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <section class="panel">
        <div class="surface-head">
            <h2>Most-starred projects</h2>
            @include('public.partials.info-tip', [
                'label' => 'About most-starred projects',
                'text' => 'This table lists the ten most-starred public projects with their languages, license, stars, and forks. Missing counts stay blank.',
            ])
        </div>
        <p class="hint">Language and license against stars and forks for the ten most-starred public projects.</p>
        <div class="table-wrap">
            <table class="sortable-table">
                <thead><tr>
                    <th data-sort-type="text">Project</th>
                    <th data-sort-type="text">Languages</th>
                    <th data-sort-type="text">License</th>
                    <th data-sort-type="number">Stars</th>
                    <th data-sort-type="number">Forks</th>
                </tr></thead>
                <tbody>
                @forelse($starred as $project)
                    <tr>
                        <td data-sort-value="{{ $project->full_name }}">
                            <span class="project-name-row">
                                <a href="{{ route('project', $project->id) }}">{{ $project->full_name }}</a>
                                @include('public.partials.compare-toggle', ['project' => $project])
                            </span>
                        </td>
                        <td data-sort-value="{{ $project->displayLanguages()[0] ?? '' }}">@include('public.partials.language-badges', ['project' => $project])</td>
                        <td data-sort-value="{{ $project->license_spdx }}">{{ $project->license_spdx }}</td>
                        <td class="tabular" data-sort-value="{{ $project->stars ?? '' }}">{{ $project->stars ?? '—' }}</td>
                        <td class="tabular" data-sort-value="{{ $project->forks ?? '' }}">{{ $project->forks ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">No starred projects yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @include('public.partials.trend-series', [
        'title' => 'Language trends',
        'prefix' => 'language',
        'trends' => $languageTrends,
        'help' => 'Language trend charts use daily catalog_language_observations built from stored language snapshots. A project with several languages increments each language once. Days with no language snapshot stay gaps. Absolute growth, proportional share, newly created cohort, and activity inside a consistent historical cohort are separate series. Charts describe the observed catalog. /api/v1/aggregations/languages returns the same contributing-project counts.',
    ])

    @include('public.partials.trend-series', [
        'title' => 'Category trends',
        'prefix' => 'category',
        'trends' => $categoryTrends,
        'help' => 'Category trend charts use daily catalog_category_observations. Category totals can overlap, matching overview copy. Missing days stay gaps. Absolute growth, proportional share, newly created cohort, and activity inside a consistent historical cohort are separate series. Charts describe the observed catalog. /api/v1/aggregations/categories returns the same contributing-project counts.',
    ])

    <section class="panel">
        <div class="surface-head">
            <h2>Language and license pairs</h2>
            @include('public.partials.info-tip', [
                'label' => 'About language and license pairs',
                'text' => 'Each row counts how often a language appears with a recognized license in the public catalog. A project can contribute to more than one language pair.',
            ])
        </div>
        <p class="hint">How often a language appears with a license in the public catalog.</p>
        <ul class="category-list">
            @forelse($language_license_pairs as $row)
                <li>
                    <span>{{ $row['name'] }}</span>
                    <span class="tabular">{{ $row['projects'] }}</span>
                </li>
            @empty
                <li>No pairs yet.</li>
            @endforelse
        </ul>
    </section>
@endsection
