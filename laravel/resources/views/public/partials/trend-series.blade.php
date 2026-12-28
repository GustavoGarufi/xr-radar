@php
    $seriesMeta = [
        'absolute_growth' => [
            'title' => 'Absolute growth',
            'hint' => 'Project counts for each observed day. Missing days stay gaps.',
        ],
        'proportional_share' => [
            'title' => 'Proportional share',
            'hint' => 'Share of contributing projects on each observed day. Missing days stay gaps.',
        ],
        'newly_created_cohort' => [
            'title' => 'Newly created cohort',
            'hint' => 'Projects whose GitHub creation date falls on that observed day. Missing days stay gaps.',
        ],
        'historical_cohort' => [
            'title' => 'Historical cohort activity',
            'hint' => 'Projects that already existed at the start of the window. Missing days stay gaps.',
        ],
    ];
@endphp
<section class="panel">
    <div class="surface-head">
        <h2>{{ $title }}</h2>
        @include('public.partials.info-tip', [
            'label' => 'About '.$title,
            'text' => $help,
        ])
    </div>
    <p class="hint">{{ $trends['observed_catalog_note'] }} {{ $trends['series_note'] }} Contributing projects on the latest observed day: {{ $trends['latest_contributing_project_count'] }}.</p>
    @if(! $trends['drawable'])
        <p class="empty">A trend needs at least {{ $trends['minimum_contributing_projects'] }} contributing projects. Current contributing-project count: {{ $trends['latest_contributing_project_count'] }}.</p>
    @else
        <div class="trend-grid">
            @foreach($seriesMeta as $key => $meta)
                <section class="trend-card">
                    <div class="surface-head">
                        <h3>{{ $meta['title'] }}</h3>
                        @include('public.partials.info-tip', [
                            'label' => 'About '.$title.' '.$meta['title'],
                            'text' => $meta['hint'].' This series is not mixed with the other three. Charts describe the observed catalog.',
                        ])
                    </div>
                    <p class="hint">{{ $meta['hint'] }}</p>
                    <canvas id="{{ $prefix }}-{{ $key }}-chart" height="160" aria-label="{{ $title }} {{ $meta['title'] }}"></canvas>
                </section>
            @endforeach
        </div>
    @endif
    <div class="table-wrap">
        <table class="sortable-table">
            <caption>Latest observed {{ strtolower($title) }} counts</caption>
            <thead><tr>
                <th data-sort-type="text">Name</th>
                <th data-sort-type="number">Projects</th>
                <th data-sort-type="number">Contributing projects</th>
            </tr></thead>
            <tbody>
            @forelse($trends['latest'] as $row)
                <tr>
                    <td>{{ $row['name'] }}</td>
                    <td class="tabular" data-sort-value="{{ $row['projects'] }}">{{ $row['projects'] }}</td>
                    <td class="tabular" data-sort-value="{{ $row['contributing_project_count'] }}">{{ $row['contributing_project_count'] }}</td>
                </tr>
            @empty
                <tr><td colspan="3">No dated observations yet. Missing days stay gaps.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@if($trends['drawable'])
    @push('scripts')
        @foreach($seriesMeta as $key => $meta)
            <script type="application/json" id="{{ $prefix }}-{{ $key }}-data">@json($trends['series'][$key])</script>
        @endforeach
    @endpush
@endif
