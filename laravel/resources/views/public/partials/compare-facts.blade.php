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
                <td>Fork-to-star</td>
                @foreach($projects as $project)
                    <td class="tabular">{{ $project['fork_to_star'] ?? '—' }}</td>
                @endforeach
            </tr>
            <tr>
                <td>7-day fork change</td>
                @foreach($projects as $project)
                    <td class="tabular">{{ (($project['fork_growth_7d']['status'] ?? '') === 'known') ? $project['fork_growth_7d']['absolute'] : 'Unknown' }}</td>
                @endforeach
            </tr>
            <tr>
                <td>30-day fork change</td>
                @foreach($projects as $project)
                    <td class="tabular">{{ (($project['fork_growth_30d']['status'] ?? '') === 'known') ? $project['fork_growth_30d']['absolute'] : 'Unknown' }}</td>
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
                    <td>
                        @if(! empty($project['language_links']))
                            <span class="language-badges">
                                @foreach($project['language_links'] as $language)
                                    <a class="language-badge" href="{{ $language['href'] }}">{{ $language['name'] }}</a>
                                @endforeach
                            </span>
                        @else
                            —
                        @endif
                    </td>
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
                        @if(! empty($project['owner_href']) && ! empty($project['owner_login']))
                            <a href="{{ $project['owner_href'] }}">{{ $project['owner_login'] }}</a>
                        @else
                            {{ $project['owner_login'] ?: '—' }}
                        @endif
                    </td>
                @endforeach
            </tr>
            <tr>
                <td>Top contributors</td>
                @foreach($projects as $project)
                    <td>
                        @php $contributors = $project['contributors'] ?? []; @endphp
                        @if(! empty($contributors['missing']) || empty($contributors['top']))
                            {{ $contributors['coverage_label'] ?? 'Contributors not collected' }}
                        @else
                            <ol class="compare-contributors">
                                @foreach($contributors['top'] as $contributor)
                                    <li>
                                        @if(! empty($contributor['href']) && ! empty($contributor['login']))
                                            <a href="{{ $contributor['href'] }}">{{ $contributor['login'] }}</a>
                                        @else
                                            {{ $contributor['login'] ?: 'Unknown account' }}
                                        @endif
                                        <span class="tabular">{{ $contributor['contributions'] }}</span>
                                    </li>
                                @endforeach
                            </ol>
                            @if(! empty($contributors['incomplete']))
                                <p class="hint">{{ $contributors['coverage_label'] }}</p>
                            @endif
                            <a class="compare-view-all" href="{{ $contributors['view_all_href'] }}">View all</a>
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
