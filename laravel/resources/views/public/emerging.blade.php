@extends('layouts.public')
@section('title', 'XR Radar — Emerging')
@section('content')
    @php
        $filters = $discovery['filters'] ?? [];
        $window = (int) ($discovery['window'] ?? 30);
        $queryBase = collect($filters)->except(['page'])->filter(fn ($value) => $value !== null && $value !== '')->all();
        $withValue = function (string $key, string $value) use ($queryBase) {
            $query = $queryBase;
            $query[$key] = $value;
            unset($query['page']);

            return route('emerging', $query);
        };
        $withoutValue = function (string $key) use ($queryBase) {
            $query = $queryBase;
            unset($query[$key], $query['page']);

            return route('emerging', $query);
        };
        $presetUrl = function (?string $key) use ($queryBase) {
            $query = $queryBase;
            if ($key === null || $key === '') {
                unset($query['preset']);
            } else {
                $query['preset'] = $key;
            }
            unset($query['page']);

            return route('emerging', $query);
        };
        $presetIcons = [
            'rising_forks' => 'git-fork',
            'emerging_communities' => 'users-round',
            'hidden_gems' => 'gem',
            'small_active_teams' => 'users-round',
            'beginner_friendly' => 'graduation-cap',
            'high_impact' => 'list-todo',
            'emerging_spinoffs' => 'folder-git-2',
        ];
        $sortLabels = [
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
        ];
        $activePills = [];
        foreach ([
            'language' => 'Language',
            'technology' => 'Technology',
            'license' => 'License',
            'history' => 'History',
            'max_stars' => 'Max stars',
            'max_forks' => 'Max forks',
            'max_contributors' => 'Max contributors',
        ] as $key => $label) {
            if (! filled($filters[$key] ?? null)) {
                continue;
            }
            $value = (string) $filters[$key];
            if ($key === 'history') {
                $value = $value === 'known' ? 'Window covered' : 'History unknown';
            }
            $activePills[] = ['key' => $key, 'value' => $value, 'label' => $label, 'href' => $withoutValue($key)];
        }
        $advancedOpen = collect(['technology', 'license', 'history', 'automation', 'max_stars', 'max_forks', 'max_contributors'])
            ->contains(fn ($key) => filled($filters[$key] ?? null) && ! ($key === 'automation' && ($filters[$key] ?? '') === '0'));
        $metric = fn ($value) => $value === null || $value === '' ? '—' : $value;
        $growthView = function (array $growth) use ($window) {
            if (($growth['status'] ?? '') !== 'known') {
                return ['text' => '—', 'class' => 'is-missing', 'period' => $window.' days'];
            }
            $absolute = (int) ($growth['absolute'] ?? 0);
            $text = ($absolute > 0 ? '+' : '').$absolute;
            if (($growth['relative_status'] ?? '') === 'known' && $growth['relative'] !== null) {
                $pct = round(((float) $growth['relative']) * 100, 1);
                $text .= ' ('.($pct > 0 ? '+' : '').$pct.'%)';
            }
            $class = $absolute > 0 ? 'is-up' : ($absolute < 0 ? 'is-down' : 'is-flat');

            return ['text' => $text, 'class' => $class, 'period' => $window.' days'];
        };
        $sparkline = function (array $observations, string $field) {
            $points = collect($observations)->filter(fn ($row) => $row[$field] !== null)->values();
            if ($points->count() < 3) {
                return null;
            }
            $values = $points->pluck($field)->map(fn ($value) => (float) $value);
            $min = $values->min();
            $max = $values->max();
            $span = max(1, $max - $min);
            $last = max(1, $points->count() - 1);
            $coords = $points->values()->map(function ($row, $index) use ($field, $min, $span, $last) {
                $x = round(($index / $last) * 100, 2);
                $y = round(28 - (((float) $row[$field] - $min) / $span) * 24, 2);

                return $x.','.$y;
            })->implode(' ');

            return $coords;
        };
        $sizeValue = '';
        if (($filters['max_stars'] ?? '') !== '' && (int) ($filters['max_stars'] ?? 0) === 80 && ($filters['max_contributors'] ?? '') === '') {
            $sizeValue = 'small';
        } elseif (($filters['max_contributors'] ?? '') !== '' && (int) ($filters['max_contributors'] ?? 0) === 8 && ($filters['max_stars'] ?? '') === '') {
            $sizeValue = 'team';
        }
    @endphp

    <section class="hero compact">
        <p class="eyebrow">Directory</p>
        <h1>Emerging projects</h1>
        <p class="lede">Accepted catalog projects distinct from the 90-day star-ranked lookout.</p>
    </section>

    <section class="panel">
        <div class="surface-head">
            <h2>Discovery presets</h2>
            @include('public.partials.info-tip', [
                'label' => 'About emerging filters',
                'text' => 'Presets are configurable starting points, not definitions of project quality. Relative growth needs a baseline of at least a few stored forks or stars. Zero or tiny baselines stay out of relative rankings. Insufficient history is unknown, not zero growth. Filters read stored rows and do not call GitHub.',
            ])
        </div>
        <nav class="discovery-presets" aria-label="Discovery presets">
            <a href="{{ $presetUrl(null) }}" @if(($discovery['preset'] ?? '') === '') aria-current="page" @endif>
                @include('public.partials.lucide-icon', ['name' => 'compass'])
                All projects
            </a>
            @foreach($discovery['presets'] as $key => $preset)
                <a href="{{ $presetUrl($key) }}" @if(($discovery['preset'] ?? '') === $key) aria-current="page" @endif>
                    @include('public.partials.lucide-icon', ['name' => $presetIcons[$key] ?? 'compass'])
                    {{ $preset['label'] }}
                </a>
            @endforeach
        </nav>

        <form class="emerging-primary-filters" method="get" action="{{ route('emerging') }}">
            @if(($discovery['preset'] ?? '') !== '')
                <input type="hidden" name="preset" value="{{ $discovery['preset'] }}">
            @endif
            @foreach(['technology', 'license', 'history', 'automation', 'max_forks'] as $keep)
                @if(filled($filters[$keep] ?? null))
                    <input type="hidden" name="{{ $keep }}" value="{{ $filters[$keep] }}">
                @endif
            @endforeach
            @if($sizeValue === '' && filled($filters['max_stars'] ?? null))
                <input type="hidden" name="max_stars" value="{{ $filters['max_stars'] }}">
            @endif
            @if($sizeValue === '' && filled($filters['max_contributors'] ?? null))
                <input type="hidden" name="max_contributors" value="{{ $filters['max_contributors'] }}">
            @endif
            <label>Observation period
                <select name="window">
                    @foreach([7, 30, 90] as $days)
                        <option value="{{ $days }}" @selected($window === $days)>{{ $days }} days</option>
                    @endforeach
                </select>
            </label>
            <label>Sort
                <select name="sort">
                    @foreach($sortLabels as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['sort'] ?? 'impact') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Programming language <input type="text" name="language" value="{{ $filters['language'] ?? '' }}"></label>
            <label>Project size
                <select name="size" data-emerging-size>
                    <option value="">Any size</option>
                    <option value="small" @selected($sizeValue === 'small')>Up to 80 stars</option>
                    <option value="team" @selected($sizeValue === 'team')>Up to 8 contributors</option>
                </select>
            </label>
            @if($sizeValue === 'small')
                <input type="hidden" name="max_stars" value="80">
            @elseif($sizeValue === 'team')
                <input type="hidden" name="max_contributors" value="8">
            @endif
            <button type="submit">Apply</button>
        </form>

        @if($activePills !== [])
            <div class="filter-pills" aria-label="Active filters">
                @foreach($activePills as $pill)
                    <a class="filter-pill" href="{{ $pill['href'] }}">
                        <span>{{ $pill['label'] }}: {{ $pill['value'] }}</span>
                        <span aria-hidden="true">×</span>
                        <span class="visually-hidden">Remove {{ $pill['label'] }} filter</span>
                    </a>
                @endforeach
                <a class="filter-pill" href="{{ route('emerging') }}">Clear all filters</a>
            </div>
        @endif

        <details class="advanced-filters" @if($advancedOpen) open @endif>
            <summary>
                <span>Advanced filters</span>
                @include('public.partials.info-tip', [
                    'label' => 'About advanced emerging filters',
                    'text' => 'Technology, license, history, automation, and maximum stars, forks, or contributors refine the same stored catalog ranking. Missing contributor counts stay out of a maximum-contributor filter.',
                ])
            </summary>
            <form class="filters" method="get" action="{{ route('emerging') }}">
                @if(($discovery['preset'] ?? '') !== '')
                    <input type="hidden" name="preset" value="{{ $discovery['preset'] }}">
                @endif
                <input type="hidden" name="window" value="{{ $window }}">
                <input type="hidden" name="sort" value="{{ $filters['sort'] ?? 'impact' }}">
                @if(filled($filters['language'] ?? null))
                    <input type="hidden" name="language" value="{{ $filters['language'] }}">
                @endif
                <label>Technology <input type="text" name="technology" value="{{ $filters['technology'] ?? '' }}"></label>
                <label>License <input type="text" name="license" value="{{ $filters['license'] ?? '' }}"></label>
                <label>History
                    <select name="history">
                        <option value="">Any</option>
                        <option value="known" @selected(($filters['history'] ?? '') === 'known')>Window covered</option>
                        <option value="unknown" @selected(($filters['history'] ?? '') === 'unknown')>History unknown</option>
                    </select>
                </label>
                <label>Automation
                    <select name="automation">
                        <option value="0" @selected(($filters['automation'] ?? '0') !== '1')>Exclude bots and AI agents</option>
                        <option value="1" @selected(($filters['automation'] ?? '') === '1')>Include bots and AI agents</option>
                    </select>
                </label>
                <label>Maximum stars <input type="number" name="max_stars" min="0" value="{{ $filters['max_stars'] ?? '' }}"></label>
                <label>Maximum forks <input type="number" name="max_forks" min="0" value="{{ $filters['max_forks'] ?? '' }}"></label>
                <label>Maximum contributors <input type="number" name="max_contributors" min="0" value="{{ $filters['max_contributors'] ?? '' }}"></label>
                <button type="submit">Apply</button>
            </form>
        </details>

        <p class="coverage-summary">
            {{ $discovery['total'] ?? $discovery['rows']->count() }} matching projects.
            Insufficient historical observations for the selected period: {{ $discovery['insufficient_history'] }}.
            @include('public.partials.info-tip', [
                'label' => 'About historical coverage',
                'text' => $discovery['note'].' A dash means the stored observations do not cover the selected period. Confirmed zero growth stays 0.',
            ])
        </p>
    </section>

    <section class="panel" data-emerging-discovery data-view="cards">
        <div class="surface-head emerging-results-head">
            <h2>Discovery results</h2>
            <div class="emerging-view-toggle" role="group" aria-label="Display mode">
                <button type="button" data-emerging-view="cards" aria-pressed="true">
                    @include('public.partials.lucide-icon', ['name' => 'layout-grid'])
                    Cards
                </button>
                <button type="button" data-emerging-view="table" aria-pressed="false">
                    @include('public.partials.lucide-icon', ['name' => 'table'])
                    Table
                </button>
            </div>
        </div>

        <div class="emerging-card-list">
            @forelse($discovery['rows'] as $row)
                @php
                    $project = $row['project'];
                    $languages = collect($row['languages'] ?? [])->filter()->unique()->values();
                    $visibleLanguages = $languages->take(3);
                    $overflowLanguages = $languages->slice(3)->values();
                    $topics = collect($row['topics'] ?? [])->filter()->unique()->values();
                    $visibleTopics = $topics->take(3);
                    $overflowTopics = $topics->slice(3)->values();
                    $starGrowth = $growthView($row['star_growth'] ?? []);
                    $forkGrowth = $growthView($row['fork_growth'] ?? []);
                    $starSpark = $sparkline($row['observations'] ?? [], 'stars');
                    $forkSpark = $sparkline($row['observations'] ?? [], 'forks');
                    $historyMissing = ($row['history_status'] ?? '') === 'unknown';
                    $contributorsMissing = ($row['contributors']['count'] ?? null) === null;
                    $recentPush = $row['pushed_at'] && $row['pushed_at']->gte(radar_now()->subDays(30));
                    $ownerHref = ! empty($row['owner_account_id']) ? route('account', $row['owner_account_id']) : null;
                @endphp
                <article class="opportunity-card emerging-card" data-project-id="{{ $row['id'] }}">
                    <header class="opportunity-card-head">
                        <div>
                            <p class="opportunity-kicker">
                                @include('public.partials.lucide-icon', ['name' => 'folder-git-2'])
                                <a href="{{ route('project', $row['id']) }}">{{ $row['full_name'] }}</a>
                            </p>
                            <p class="emerging-owner">
                                Owner:
                                @if($ownerHref)
                                    <a href="{{ $ownerHref }}">{{ $row['owner'] ?: '—' }}</a>
                                @else
                                    {{ $row['owner'] ?: '—' }}
                                @endif
                            </p>
                        </div>
                        <div class="opportunity-local emerging-local">
                            @include('public.partials.local-actions', ['project' => $project])
                            @include('public.partials.compare-toggle', ['project' => $project])
                        </div>
                    </header>
                    <p class="emerging-description">{{ $row['description'] ?: 'No description provided.' }}</p>
                    <div class="opportunity-badge-row">
                        @if($row['archived'])
                            <span class="status-badge is-stale">Archived</span>
                        @elseif($recentPush)
                            <span class="status-badge is-confirmed">Pushed in 30 days</span>
                        @elseif($row['pushed_at'])
                            <span class="status-badge is-unknown">Quiet</span>
                        @else
                            <span class="status-badge is-unknown">Push date unavailable</span>
                        @endif
                        @if(($row['license'] ?? '') !== '')
                            <a class="license-badge{{ ($filters['license'] ?? '') === $row['license'] ? ' is-active' : '' }}" href="{{ $withValue('license', $row['license']) }}">{{ $row['license'] }}</a>
                        @endif
                    </div>
                    @if($topics->isNotEmpty())
                        <div class="opportunity-badge-row opportunity-topics" data-chip-list>
                            <span class="opportunity-badge-kicker">
                                @include('public.partials.lucide-icon', ['name' => 'hash'])
                                Topics
                            </span>
                            @foreach($visibleTopics as $topic)
                                <a class="tech-badge{{ ($filters['technology'] ?? '') === $topic ? ' is-active' : '' }}" href="{{ $withValue('technology', $topic) }}">{{ $topic }}</a>
                            @endforeach
                            @foreach($overflowTopics as $topic)
                                <a class="tech-badge is-overflow{{ ($filters['technology'] ?? '') === $topic ? ' is-active' : '' }}" href="{{ $withValue('technology', $topic) }}" @if(($filters['technology'] ?? '') !== $topic) hidden @endif>{{ $topic }}</a>
                            @endforeach
                            @if($overflowTopics->isNotEmpty())
                                <button type="button" class="chip-more" data-chip-more aria-expanded="false">+{{ $overflowTopics->count() }}</button>
                            @endif
                        </div>
                    @endif
                    <div class="opportunity-badge-row opportunity-languages" data-chip-list>
                        <span class="opportunity-badge-kicker">
                            @include('public.partials.lucide-icon', ['name' => 'code'])
                            Languages
                        </span>
                        @forelse($visibleLanguages as $language)
                            <a class="language-badge{{ strcasecmp((string) ($filters['language'] ?? ''), $language) === 0 ? ' is-active' : '' }}" href="{{ $withValue('language', $language) }}">{{ $language }}</a>
                        @empty
                            <span class="status-badge is-unknown">Language unavailable</span>
                        @endforelse
                        @foreach($overflowLanguages as $language)
                            <a class="language-badge is-overflow{{ strcasecmp((string) ($filters['language'] ?? ''), $language) === 0 ? ' is-active' : '' }}" href="{{ $withValue('language', $language) }}" @if(strcasecmp((string) ($filters['language'] ?? ''), $language) !== 0) hidden @endif>{{ $language }}</a>
                        @endforeach
                        @if($overflowLanguages->isNotEmpty())
                            <button type="button" class="chip-more" data-chip-more aria-expanded="false">+{{ $overflowLanguages->count() }}</button>
                        @endif
                    </div>
                    <dl class="opportunity-meta emerging-meta">
                        <div>
                            <dt>Stars</dt>
                            <dd class="tabular">{{ $metric($row['stars']) }}</dd>
                        </div>
                        <div>
                            <dt>Forks</dt>
                            <dd class="tabular">{{ $metric($row['forks']) }}</dd>
                        </div>
                        <div>
                            <dt>Observed contributors</dt>
                            <dd class="tabular">
                                {{ $contributorsMissing ? '—' : $row['contributors']['count'] }}
                                @if(($row['contributors']['coverage'] ?? '') === 'partial')
                                    <span class="status-badge is-inferred">Partial</span>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt>Star growth · {{ $starGrowth['period'] }}</dt>
                            <dd class="growth-metric {{ $starGrowth['class'] }}">{{ $starGrowth['text'] }}</dd>
                        </div>
                        <div>
                            <dt>Fork growth · {{ $forkGrowth['period'] }}</dt>
                            <dd class="growth-metric {{ $forkGrowth['class'] }}">{{ $forkGrowth['text'] }}</dd>
                        </div>
                        <div>
                            <dt>Open contribution opportunities</dt>
                            <dd class="tabular">{{ $row['open_opportunities'] }}</dd>
                        </div>
                    </dl>
                    @if($starSpark || $forkSpark)
                        <div class="emerging-sparklines" aria-hidden="true">
                            @if($starSpark)
                                <svg viewBox="0 0 100 32" class="emerging-sparkline"><polyline points="{{ $starSpark }}" /></svg>
                            @endif
                            @if($forkSpark)
                                <svg viewBox="0 0 100 32" class="emerging-sparkline is-forks"><polyline points="{{ $forkSpark }}" /></svg>
                            @endif
                        </div>
                    @endif
                    <ul class="opportunity-evidence">
                        @if($historyMissing)
                            <li>
                                @include('public.partials.lucide-icon', ['name' => 'info'])
                                Insufficient historical observations for the selected period.
                            </li>
                        @endif
                        @if($contributorsMissing)
                            <li>
                                @include('public.partials.lucide-icon', ['name' => 'info'])
                                Contributor coverage has not been collected.
                            </li>
                        @elseif(($row['contributors']['coverage'] ?? '') === 'partial')
                            <li>
                                @include('public.partials.lucide-icon', ['name' => 'info'])
                                Observed contributor counts are a partial stored sample.
                            </li>
                        @endif
                        @if(($row['star_growth']['status'] ?? '') === 'known' && ($row['star_growth']['relative_status'] ?? '') === 'small_baseline')
                            <li>
                                @include('public.partials.lucide-icon', ['name' => 'info'])
                                Relative star growth is unavailable because the baseline is too small.
                            </li>
                        @endif
                    </ul>
                    <p class="opportunity-actions emerging-actions">
                        <a class="opportunity-action" href="{{ route('project', $row['id']) }}">View project</a>
                        <a class="opportunity-action" href="{{ route('contribute', ['q' => $row['full_name']]) }}">Explore contribution opportunities</a>
                        <a class="opportunity-action" href="{{ $row['html_url'] }}" rel="noreferrer">
                            Open on GitHub
                            @include('public.partials.lucide-icon', ['name' => 'external-link'])
                        </a>
                        @include('public.partials.info-tip', [
                            'label' => 'About this discovery card',
                            'text' => ($row['explanation'] ?? '').' '.$row['impact']['note'].' A small observed contributor base is not a confirmed small development team. Star, Watch, and Compare stay in this browser.',
                        ])
                    </p>
                    <details class="score-breakdown">
                        <summary>
                            <span class="score-footer-value">Impact score: {{ $row['impact']['total'] }}</span>
                            <span class="score-footer-toggle">
                                Score breakdown
                                @include('public.partials.lucide-icon', ['name' => 'chevron-down'])
                            </span>
                        </summary>
                        <div class="score-breakdown-body">
                            <div class="score-breakdown-inner">
                                @forelse($row['impact']['components'] as $component)
                                    @php
                                        $points = (int) ($component['value'] ?? 0);
                                        $width = min(100, (int) round(abs($points) / 25 * 100));
                                    @endphp
                                    <div class="score-factor">
                                        <div class="score-factor-head">
                                            <strong>{{ $component['name'] }}</strong>
                                            <span class="tabular">{{ $points > 0 ? '+'.$points : $points }}</span>
                                        </div>
                                        <div class="score-bar" aria-hidden="true"><span style="width: {{ $width }}%" class="{{ $points < 0 ? 'is-negative' : ($points === 0 ? 'is-zero' : '') }}"></span></div>
                                        <p class="hint">{{ $component['evidence'] }}</p>
                                    </div>
                                @empty
                                    <p class="hint">No stored score components.</p>
                                @endforelse
                                <p class="hint">{{ $row['impact']['note'] }}</p>
                            </div>
                        </div>
                    </details>
                </article>
            @empty
                <p class="empty">No catalog projects match these filters.</p>
            @endforelse
        </div>

        <div class="table-wrap emerging-table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Project</th>
                        <th>Stars</th>
                        <th>Forks</th>
                        <th>Star growth</th>
                        <th>Fork growth</th>
                        <th>Contributors</th>
                        <th>Opportunities</th>
                        <th>Impact</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($discovery['rows'] as $row)
                    @php
                        $starGrowth = $growthView($row['star_growth'] ?? []);
                        $forkGrowth = $growthView($row['fork_growth'] ?? []);
                    @endphp
                    <tr>
                        <td>
                            <a href="{{ route('project', $row['id']) }}">{{ $row['full_name'] }}</a>
                            <small class="hint">{{ $row['owner'] ?: '—' }}</small>
                        </td>
                        <td class="tabular">{{ $metric($row['stars']) }}</td>
                        <td class="tabular">{{ $metric($row['forks']) }}</td>
                        <td class="tabular growth-metric {{ $starGrowth['class'] }}">{{ $starGrowth['text'] }}</td>
                        <td class="tabular growth-metric {{ $forkGrowth['class'] }}">{{ $forkGrowth['text'] }}</td>
                        <td class="tabular">{{ ($row['contributors']['count'] ?? null) === null ? '—' : $row['contributors']['count'] }}</td>
                        <td class="tabular">{{ $row['open_opportunities'] }}</td>
                        <td class="tabular">{{ $row['impact']['total'] }}</td>
                    </tr>
                    <tr class="emerging-table-score">
                        <td colspan="8">
                            <details class="score-breakdown">
                                <summary>
                                    <span class="score-footer-value">Impact score: {{ $row['impact']['total'] }}</span>
                                    <span class="score-footer-toggle">
                                        Score breakdown
                                        @include('public.partials.lucide-icon', ['name' => 'chevron-down'])
                                    </span>
                                </summary>
                                <div class="score-breakdown-body">
                                    <div class="score-breakdown-inner">
                                        @foreach($row['impact']['components'] as $component)
                                            <p class="hint"><strong>{{ $component['name'] }}:</strong> {{ $component['value'] }}. {{ $component['evidence'] }}</p>
                                        @endforeach
                                        <p class="hint">{{ $row['impact']['note'] }}</p>
                                    </div>
                                </div>
                            </details>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8">No catalog projects match these filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @isset($discovery['paginator'])
            {{ $discovery['paginator']->links('public.pagination') }}
        @endisset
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
