@extends('layouts.public')
@section('title', 'XR Radar — Compare')
@section('content')
    <section class="hero compact">
        <h1>Compare</h1>
        <p class="lede">Compare up to {{ $limit }} publicly visible projects using stored catalog facts. Missing metrics stay blank. Unpublished IDs are refused. The comparison drawer on other public pages is the usual way to build this selection. This page remains a deep-link fallback.</p>
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Project IDs</h2>
            @include('public.partials.info-tip', [
                'label' => 'About compare IDs',
                'text' => 'Enter up to '.$limit.' catalog project IDs. Comparison uses stored facts only and makes no GitHub request. Hidden, private, unrecognized-license, and unknown IDs are refused with the same publication policy as project pages. /api/v1/compare returns the same stored facts.',
            ])
        </div>
        <form class="filters" method="get" action="{{ route('compare') }}">
            <label>IDs <input type="text" name="ids" value="{{ request('ids') }}" placeholder="12,34,56" maxlength="80"></label>
            <button type="submit">Compare</button>
        </form>
        <p class="hint">Use catalog IDs from project pages. At most {{ $limit }} visible projects can be compared at once.</p>
    </section>

    @if($projects->isNotEmpty())
        <section class="panel">
            <div class="surface-head">
                <h2>Stored facts</h2>
                @include('public.partials.info-tip', [
                    'label' => 'About compared facts',
                    'text' => 'Each column is one visible project. Stars, forks, license, languages, last push, archive state, collected issue counts, owner, latest observed release, documented compatibility, and stored health signals come from catalog facts. Compatibility facts cite a stored source path. Absence means not documented here, not incompatible. Missing metrics stay blank and are not filled as zero. Health signals are not a quality score.',
                ])
            </div>
            <p class="hint">{{ $sample_note ?? 'Comparison uses stored catalog facts only. Missing metrics stay blank.' }}</p>
            <div class="table-wrap">
                <table class="sortable-table">
                    <caption>Compared projects</caption>
                    <thead>
                        <tr>
                            <th data-sort-type="text">Fact</th>
                            @foreach($projects as $project)
                                <th data-sort-type="text"><a href="{{ route('project', $project['id']) }}">{{ $project['full_name'] }}</a></th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Stars</td>
                            @foreach($projects as $project)
                                <td class="tabular">{{ $project['stars'] ?? '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Forks</td>
                            @foreach($projects as $project)
                                <td class="tabular">{{ $project['forks'] ?? '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>License</td>
                            @foreach($projects as $project)
                                <td>{{ $project['license_spdx'] ?: '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Languages</td>
                            @foreach($projects as $project)
                                <td>{{ $project['display_languages'] ? implode(', ', $project['display_languages']) : '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Last push</td>
                            @foreach($projects as $project)
                                <td>{{ $project['pushed_at'] ?: '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Archive</td>
                            @foreach($projects as $project)
                                <td>{{ $project['archived'] ? 'Archived' : 'Active listing' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Open issues</td>
                            @foreach($projects as $project)
                                <td class="tabular">{{ $project['open_issue_count'] ?? '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Open bugs</td>
                            @foreach($projects as $project)
                                <td class="tabular">{{ $project['open_bug_count'] ?? '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Owner</td>
                            @foreach($projects as $project)
                                <td>
                                    @if($project['owner_account_id'])
                                        <a href="{{ route('account', $project['owner_account_id']) }}">{{ $project['owner_login'] }}</a>
                                    @else
                                        {{ $project['owner_login'] ?: '—' }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Latest observed release</td>
                            @foreach($projects as $project)
                                <td>{{ $project['latest_release_at'] ?: '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Community file share</td>
                            @foreach($projects as $project)
                                <td class="tabular">{{ $project['health']['community_health_percentage'] ?? '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Responsiveness</td>
                            @foreach($projects as $project)
                                <td>{{ $project['health']['responsiveness'] ?? '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Median time to close (hours)</td>
                            @foreach($projects as $project)
                                <td class="tabular">{{ $project['health']['median_close_hours'] ?? '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Median open issue age (hours)</td>
                            @foreach($projects as $project)
                                <td class="tabular">{{ $project['health']['median_open_issue_age_hours'] ?? '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Issue history coverage</td>
                            @foreach($projects as $project)
                                <td>{{ $project['health']['issue_coverage'] ?? '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Pull request coverage</td>
                            @foreach($projects as $project)
                                <td>{{ $project['health']['pull_coverage'] ?? '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Community coverage</td>
                            @foreach($projects as $project)
                                <td>{{ $project['health']['community_coverage'] ?? '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>Documented compatibility</td>
                            @foreach($projects as $project)
                                <td>
                                    @if(! empty($project['compatibility']))
                                        <ul>
                                            @foreach($project['compatibility'] as $fact)
                                                <li>{{ $fact['display_value'] }} <span class="hint">{{ $fact['source_path'] }}: {{ $fact['excerpt'] }}</span></li>
                                            @endforeach
                                        </ul>
                                    @else
                                        {{ $project['compatibility_note'] ?: '—' }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@endsection
