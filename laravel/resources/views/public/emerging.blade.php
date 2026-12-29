@extends('layouts.public')
@section('title', 'XR Radar — Emerging')
@section('content')
    <section class="hero compact">
        <h1>Emerging projects</h1>
        <p class="lede">Accepted catalog projects that are distinct from the 90-day star-ranked lookout. XR relevance is required before a repository enters these lists. Growth windows use stored observations. Missing history stays unknown.</p>
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Discovery filters</h2>
            @include('public.partials.info-tip', [
                'label' => 'About emerging filters',
                'text' => 'Presets are configurable starting points, not definitions of project quality. Relative growth needs a baseline of at least a few stored forks or stars. Zero or tiny baselines stay out of relative rankings. Insufficient history is unknown, not zero growth. Filters read stored rows and do not call GitHub.',
            ])
        </div>
        <form class="filters" method="get" action="{{ route('emerging') }}">
            <label>Preset
                <select name="preset">
                    <option value="">None</option>
                    @foreach($discovery['presets'] as $key => $preset)
                        <option value="{{ $key }}" @selected(($discovery['preset'] ?? '') === $key)>{{ $preset['label'] }}</option>
                    @endforeach
                </select>
            </label>
            <label>Window
                <select name="window">
                    @foreach([7, 30, 90] as $days)
                        <option value="{{ $days }}" @selected((int) ($discovery['window'] ?? 30) === $days)>{{ $days }} days</option>
                    @endforeach
                </select>
            </label>
            <label>Sort
                <select name="sort">
                    @foreach([
                        'impact' => 'Contribution impact',
                        'fork_growth' => 'Absolute fork growth',
                        'relative_fork_growth' => 'Relative fork growth',
                        'star_growth' => 'Absolute star growth',
                        'relative_star_growth' => 'Relative star growth',
                        'contributors' => 'Known contributors',
                        'new_contributors' => 'New observed contributors',
                        'stars' => 'Stars',
                        'forks' => 'Forks',
                        'age' => 'Repository age',
                        'pushed' => 'Recent push',
                        'opportunities' => 'Open opportunities',
                        'responsiveness' => 'Maintainer responsiveness',
                        'external_pulls' => 'External pull request acceptance',
                    ] as $value => $label)
                        <option value="{{ $value }}" @selected(($discovery['filters']['sort'] ?? 'impact') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Language <input type="text" name="language" value="{{ $discovery['filters']['language'] ?? '' }}"></label>
            <label>Technology <input type="text" name="technology" value="{{ $discovery['filters']['technology'] ?? '' }}"></label>
            <label>License <input type="text" name="license" value="{{ $discovery['filters']['license'] ?? '' }}"></label>
            <label>History
                <select name="history">
                    <option value="">Any</option>
                    <option value="known" @selected(($discovery['filters']['history'] ?? '') === 'known')>Window covered</option>
                    <option value="unknown" @selected(($discovery['filters']['history'] ?? '') === 'unknown')>History unknown</option>
                </select>
            </label>
            <label>Automation
                <select name="automation">
                    <option value="0" @selected(($discovery['filters']['automation'] ?? '0') !== '1')>Exclude bots and AI agents</option>
                    <option value="1" @selected(($discovery['filters']['automation'] ?? '') === '1')>Include bots and AI agents</option>
                </select>
            </label>
            <button type="submit">Apply</button>
        </form>
        <p class="hint">{{ $discovery['note'] }} Projects with insufficient history in this result: {{ $discovery['insufficient_history'] }}.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Project</th>
                        <th>Forks</th>
                        <th>Fork growth</th>
                        <th>Stars</th>
                        <th>Star growth</th>
                        <th>Contributors</th>
                        <th>Impact</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($discovery['rows'] as $row)
                    <tr>
                        <td>
                            <a href="{{ route('project', $row['id']) }}">{{ $row['full_name'] }}</a>
                            <small class="hint">{{ $row['explanation'] }}</small>
                        </td>
                        <td class="tabular">{{ $row['forks'] ?? '—' }}</td>
                        <td class="tabular">{{ ($row['fork_growth']['status'] ?? '') === 'known' ? (($row['fork_growth']['absolute'] > 0 ? '+' : '').$row['fork_growth']['absolute']) : 'Unknown' }}</td>
                        <td class="tabular">{{ $row['stars'] ?? '—' }}</td>
                        <td class="tabular">{{ ($row['star_growth']['status'] ?? '') === 'known' ? (($row['star_growth']['absolute'] > 0 ? '+' : '').$row['star_growth']['absolute']) : 'Unknown' }}</td>
                        <td class="tabular">{{ $row['contributors']['count'] === null ? 'Unknown' : $row['contributors']['count'] }}</td>
                        <td class="tabular">
                            {{ $row['impact']['total'] }}
                            <details>
                                <summary>Why</summary>
                                <ul>
                                    @foreach($row['impact']['components'] as $component)
                                        <li>{{ $component['name'] }}: {{ $component['value'] }}. {{ $component['evidence'] }}</li>
                                    @endforeach
                                </ul>
                            </details>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7">No catalog projects match these filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Emerging projects</h2>
            @include('public.partials.info-tip', [
                'label' => 'About emerging projects',
                'text' => 'These are accepted visible projects first seen or created on GitHub in the last 90 days, excluding the separate lookout list. Lookout remains the top 5 visible projects created in 90 days, ranked by stars. /api/v1/emerging returns the same membership.',
            ])
        </div>
        <p class="hint">{{ $lookout_note }} {{ $relevance_note }}</p>
        @include('public.partials.emerging-list', [
            'projects' => $projects,
            'empty' => 'No emerging catalog projects are outside the current lookout list.',
        ])
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>New from established XR contributors</h2>
            @include('public.partials.info-tip', [
                'label' => 'About established-contributor leads',
                'text' => 'These are recent accepted visible projects owned by accounts with stored commit contributions on at least two publicly visible projects. Contributor coverage can still be a sample. A prior contribution is a lead, not automatic catalog membership.',
            ])
        </div>
        @include('public.partials.emerging-list', [
            'projects' => $established_contributors,
            'empty' => 'No recent catalog projects from established XR contributors are stored yet.',
        ])
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>From operator-tracked creators</h2>
            @include('public.partials.info-tip', [
                'label' => 'About tracked-creator leads',
                'text' => 'These are accepted visible catalog projects owned by creators an operator tracks. Browser Follow stays in this browser and does not drive this list. Tracking a creator does not import every repository they own.',
            ])
        </div>
        @include('public.partials.emerging-list', [
            'projects' => $tracked_creators,
            'empty' => 'No accepted catalog projects from operator-tracked creators are stored yet.',
        ])
        <p class="hint">{{ $sample_note }}</p>
    </section>
@endsection
