@extends('layouts.public')
@section('title', 'XR Radar — Contribute')
@section('content')
    @php
        $csv = function (?string $value): array {
            return array_values(array_filter(array_map('trim', explode(',', (string) $value)), fn ($item) => $item !== ''));
        };
        $activeLabels = $csv($filters['label'] ?? '');
        $activeLanguages = $csv($filters['language'] ?? '');
        $activeTechnologies = $csv($filters['technology'] ?? '');
        $queryBase = collect($filters)->except(['page', 'small_ids'])->filter(fn ($value) => $value !== null && $value !== '')->all();
        $withValue = function (string $key, string $value) use ($queryBase, $csv) {
            $query = $queryBase;
            $current = $csv($query[$key] ?? '');
            if (! in_array($value, $current, true)) {
                $current[] = $value;
            }
            $query[$key] = implode(',', $current);
            unset($query['page']);

            return route('contribute', $query);
        };
        $withoutValue = function (string $key, ?string $value = null) use ($queryBase, $csv) {
            $query = $queryBase;
            if ($value === null) {
                unset($query[$key]);
            } else {
                $remaining = array_values(array_filter($csv($query[$key] ?? ''), fn ($item) => strcasecmp($item, $value) !== 0));
                if ($remaining === []) {
                    unset($query[$key]);
                } else {
                    $query[$key] = implode(',', $remaining);
                }
            }
            unset($query['page']);

            return route('contribute', $query);
        };
        $quickUrl = function (array $overrides) use ($queryBase) {
            $query = $queryBase;
            foreach ($overrides as $key => $value) {
                if ($value === null || $value === '') {
                    unset($query[$key]);
                } else {
                    $query[$key] = $value;
                }
            }
            unset($query['page']);

            return route('contribute', $query);
        };
        $advancedOpen = collect(['q', 'language', 'technology', 'type', 'difficulty', 'effort', 'assignment', 'activity', 'hardware', 'license', 'freshness', 'automation', 'label', 'small', 'bookmarked'])
            ->contains(fn ($key) => filled($filters[$key] ?? null));
        $maintenanceLabels = [
            'recent_push' => 'Pushed in 30 days',
            'quiet' => 'Quiet',
            'archived' => 'Archived',
            'unknown' => 'Unknown activity',
        ];
        $typeLabels = ['beginner' => 'Beginner', 'help_wanted' => 'Help wanted', 'documentation' => 'Documentation', 'testing' => 'Testing', 'bug' => 'Bug'];
        $activePills = [];
        foreach ($activeLabels as $label) {
            $activePills[] = ['key' => 'label', 'value' => $label, 'label' => 'Label', 'href' => $withoutValue('label', $label)];
        }
        foreach ($activeLanguages as $language) {
            $activePills[] = ['key' => 'language', 'value' => $language, 'label' => 'Language', 'href' => $withoutValue('language', $language)];
        }
        foreach ($activeTechnologies as $technology) {
            $activePills[] = ['key' => 'technology', 'value' => $technology, 'label' => 'Technology', 'href' => $withoutValue('technology', $technology)];
        }
        foreach ([
            'q' => 'Search',
            'type' => 'Type',
            'difficulty' => 'Difficulty',
            'effort' => 'Effort',
            'assignment' => 'Assignment',
            'activity' => 'Activity',
            'hardware' => 'Hardware',
            'license' => 'License',
            'freshness' => 'Freshness',
            'small' => 'Small projects',
            'bookmarked' => 'Bookmarked',
            'recommended' => 'Recommended',
        ] as $key => $label) {
            if (! filled($filters[$key] ?? null)) {
                continue;
            }
            $value = (string) $filters[$key];
            if ($key === 'type') {
                $value = $typeLabels[$value] ?? $value;
            }
            if ($key === 'small' || $key === 'bookmarked' || $key === 'recommended') {
                $value = 'On';
            }
            $href = $withoutValue($key);
            if ($key === 'bookmarked') {
                $hrefQuery = collect($queryBase)->except(['bookmarked', 'bookmark_ids', 'page'])->all();
                $href = route('contribute', $hrefQuery);
            }
            if ($key === 'recommended') {
                $hrefQuery = collect($queryBase)->except(['recommended', 'prefs_applied', 'pref_languages', 'pref_technologies', 'pref_hardware', 'pref_difficulty', 'pref_types', 'page'])->all();
                $href = route('contribute', $hrefQuery);
            }
            $activePills[] = ['key' => $key, 'value' => $value, 'label' => $label, 'href' => $href];
        }
        $hiddenKeep = collect($filters)->only(['label', 'small', 'bookmarked', 'bookmark_ids', 'recommended', 'prefs_applied', 'pref_languages', 'pref_technologies', 'pref_hardware', 'pref_difficulty', 'pref_types'])->filter(fn ($value) => $value !== null && $value !== '');
    @endphp

    <section class="hero compact">
        <p class="eyebrow">Directory</p>
        <h1>Contribute</h1>
        <p class="lede">Open issues across the public catalog whose stored GitHub labels match contribution variations.</p>
    </section>

    <details class="panel contribute-prefs" data-contribute-prefs-panel @if(! empty($recommendation['active'])) open @endif>
        <summary>
            <span>Your preferences</span>
            @include('public.partials.info-tip', [
                'label' => 'About local contribution preferences',
                'text' => 'Languages, technologies, hardware, difficulty, and contribution types are stored in this browser. Recommended for you uses those preferences against stored issues. Bookmarks and tracker statuses stay local. XR Radar does not claim issues, comment, fork, or open pull requests.',
            ])
        </summary>
        <form class="filters" data-contribute-prefs>
            <label>Languages <input type="text" name="languages" placeholder="C#, JavaScript"></label>
            <label>Technologies <input type="text" name="technologies" placeholder="openxr, webxr"></label>
            <label>Hardware <input type="text" name="hardware" placeholder="quest"></label>
            <label>Difficulty
                <select name="difficulty">
                    <option value="">Any</option>
                    <option value="beginner">Beginner (inferred)</option>
                    <option value="intermediate">Intermediate (inferred)</option>
                </select>
            </label>
            <label>Types <input type="text" name="types" placeholder="beginner, help_wanted"></label>
            <button type="submit">Save preferences</button>
        </form>
        <p class="hint" data-contribute-pref-note>Preferences stay in this browser.</p>
    </details>
    @if(! empty($recommendation['notes']))
        @foreach($recommendation['notes'] as $note)
            <p class="hint" data-contribute-recommendation-note>{{ $note }}</p>
        @endforeach
    @endif

    <nav class="quick-filters" aria-label="Quick filters">
        <a href="{{ route('contribute', ['recommended' => 1]) }}" data-contribute-recommended @if(($filters['recommended'] ?? '') === '1') aria-current="page" @endif>Recommended for you</a>
        <a href="{{ $quickUrl(['type' => 'beginner']) }}" @if(($filters['type'] ?? '') === 'beginner') aria-current="page" @endif>Good first issue</a>
        <a href="{{ $quickUrl(['type' => 'help_wanted']) }}" @if(($filters['type'] ?? '') === 'help_wanted') aria-current="page" @endif>Help wanted</a>
        <a href="{{ $quickUrl(['small' => '1']) }}" @if(($filters['small'] ?? '') === '1') aria-current="page" @endif>Small projects</a>
        <a href="{{ $quickUrl(['assignment' => 'unassigned']) }}" @if(($filters['assignment'] ?? '') === 'unassigned') aria-current="page" @endif>Unassigned</a>
        <a href="{{ $quickUrl(['bookmarked' => '1']) }}" data-contribute-bookmarked @if(($filters['bookmarked'] ?? '') === '1') aria-current="page" @endif>Bookmarked</a>
    </nav>

    @if($activePills !== [])
        <div class="filter-pills" aria-label="Active filters">
            @foreach($activePills as $pill)
                <a class="filter-pill" href="{{ $pill['href'] }}">
                    <span>{{ $pill['label'] }}: {{ $pill['value'] }}</span>
                    <span aria-hidden="true">×</span>
                    <span class="visually-hidden">Remove {{ $pill['label'] }} filter</span>
                </a>
            @endforeach
            <a class="filter-pill" href="{{ route('contribute') }}">Clear all filters</a>
        </div>
    @endif

    <details class="panel advanced-filters" @if($advancedOpen) open @endif>
        <summary>
            <span>Advanced filters</span>
            @include('public.partials.info-tip', [
                'label' => 'About contribution filters',
                'text' => 'Filters query stored issues. They do not call GitHub. Difficulty and effort are inferred from labels and labeled as inferred. Assignment unknown means the assignee list has not been collected. Unassigned is confirmed only when GitHub reported zero assignees, and it is not treated as available.',
            ])
        </summary>
        <form class="filters" method="get" action="{{ route('contribute') }}">
            @foreach($hiddenKeep as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <label>Search <input type="search" name="q" value="{{ $filters['q'] ?? '' }}"></label>
            <label>Language <input type="text" name="language" value="{{ $filters['language'] ?? '' }}"></label>
            <label>Technology <input type="text" name="technology" value="{{ $filters['technology'] ?? '' }}"></label>
            <label>Type
                <select name="type">
                    <option value="">Any</option>
                    @foreach($typeLabels as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Difficulty
                <select name="difficulty">
                    <option value="">Any</option>
                    <option value="beginner" @selected(($filters['difficulty'] ?? '') === 'beginner')>Beginner, inferred</option>
                    <option value="intermediate" @selected(($filters['difficulty'] ?? '') === 'intermediate')>Intermediate, inferred</option>
                    <option value="unknown" @selected(($filters['difficulty'] ?? '') === 'unknown')>Unknown</option>
                </select>
            </label>
            <label>Effort
                <select name="effort">
                    <option value="">Any</option>
                    <option value="small" @selected(($filters['effort'] ?? '') === 'small')>Small, inferred</option>
                    <option value="medium" @selected(($filters['effort'] ?? '') === 'medium')>Medium, inferred</option>
                    <option value="unknown" @selected(($filters['effort'] ?? '') === 'unknown')>Unknown</option>
                </select>
            </label>
            <label>Assignment
                <select name="assignment">
                    <option value="">Any</option>
                    <option value="unassigned" @selected(($filters['assignment'] ?? '') === 'unassigned')>Unassigned, confirmed</option>
                    <option value="assigned" @selected(($filters['assignment'] ?? '') === 'assigned')>Assigned, confirmed</option>
                    <option value="unknown" @selected(($filters['assignment'] ?? '') === 'unknown')>Assignment unknown</option>
                </select>
            </label>
            <label>Repository activity
                <select name="activity">
                    <option value="">Any</option>
                    <option value="recent" @selected(($filters['activity'] ?? '') === 'recent')>Pushed in 30 days</option>
                    <option value="archived" @selected(($filters['activity'] ?? '') === 'archived')>Archived</option>
                    <option value="unknown" @selected(($filters['activity'] ?? '') === 'unknown')>Unknown activity</option>
                </select>
            </label>
            <label>Hardware <input type="text" name="hardware" value="{{ $filters['hardware'] ?? '' }}" placeholder="Documented compatibility"></label>
            <label>License <input type="text" name="license" value="{{ $filters['license'] ?? '' }}"></label>
            <label>Issue freshness
                <select name="freshness">
                    <option value="">Any</option>
                    <option value="7d" @selected(($filters['freshness'] ?? '') === '7d')>Updated in 7 days</option>
                </select>
            </label>
            <label>Automation
                <select name="automation">
                    <option value="0" @selected(($filters['automation'] ?? '0') !== '1')>Exclude bots and AI agents from contributor counts</option>
                    <option value="1" @selected(($filters['automation'] ?? '') === '1')>Include bots and AI agents in contributor counts</option>
                </select>
            </label>
            <label>Sort
                <select name="sort">
                    <option value="score" @selected(($filters['sort'] ?? 'score') === 'score')>Opportunity score</option>
                    <option value="updated" @selected(($filters['sort'] ?? '') === 'updated')>Updated</option>
                    <option value="created" @selected(($filters['sort'] ?? '') === 'created')>Created</option>
                    <option value="comments" @selected(($filters['sort'] ?? '') === 'comments')>Comments</option>
                </select>
            </label>
            <button type="submit">Apply</button>
        </form>
    </details>

    <section class="panel" data-contribute-list>
        <div class="surface-head">
            <h2>Open opportunities</h2>
            @include('public.partials.info-tip', [
                'label' => 'About the opportunity score',
                'text' => 'The score adds stored invitation labels, confirmed assignment, inferred competing pull requests, recent pushes, stored close times, stored external merges, and title length. Missing evidence stays unscored. The score is an estimate, not a claim that an issue is available.',
            ])
        </div>
        <div class="opportunity-list">
            @forelse($opportunities as $issue)
                @php
                    $primaryLanguage = trim((string) ($issue['language'] ?? ''));
                    $languages = collect([$primaryLanguage !== '' ? $primaryLanguage : null])->merge($issue['languages'] ?? [])->filter()->unique()->values();
                    if ($primaryLanguage === '') {
                        $primaryLanguage = (string) ($languages->first() ?? '');
                    }
                    $visibleLanguages = $languages->take(3);
                    $overflowLanguages = $languages->slice(3)->values();
                    $topics = collect($issue['topics'] ?? [])->filter()->unique()->values();
                    $visibleTopics = $topics->take(3);
                    $overflowTopics = $topics->slice(3)->values();
                    $labels = collect($issue['labels'] ?? [])->filter()->values();
                    $visibleLabels = $labels->take(6);
                    $overflowLabels = $labels->slice(6)->values();
                    $activityLabel = $maintenanceLabels[$issue['maintenance'] ?? 'unknown'] ?? 'Unknown activity';
                    $verified = radar_date($issue['verified_at'] ?? null, 'Unknown');
                    $languageActive = fn ($language) => collect($activeLanguages)->contains(fn ($item) => strcasecmp($item, $language) === 0);
                    $labelActive = fn ($label) => collect($activeLabels)->contains(fn ($item) => strcasecmp($item, $label) === 0);
                    $licenseLabel = trim((string) ($issue['license'] ?? '')) !== '' ? $issue['license'] : 'Unknown';
                    $assignmentKind = $issue['assignment']['kind'] ?? 'unknown';
                @endphp
                <article class="opportunity-card" data-opportunity-id="{{ $issue['id'] }}" data-languages="{{ implode(',', $issue['languages']) }}" data-topics="{{ implode(',', $issue['topics']) }}" data-types="{{ implode(',', $issue['types']) }}" data-difficulty="{{ $issue['difficulty']['value'] }}" data-score="{{ $issue['score'] }}">
                    <header class="opportunity-card-head">
                        <p class="opportunity-kicker">
                            @include('public.partials.lucide-icon', ['name' => 'folder-git-2'])
                            <a href="{{ $issue['project_href'] }}">{{ $issue['project_name'] }}</a>
                            <span class="opportunity-number">
                                @include('public.partials.lucide-icon', ['name' => 'circle-dot'])
                                #{{ $issue['number'] }}
                            </span>
                        </p>
                        <div class="opportunity-local">
                            <button type="button" class="bookmark-toggle" data-opportunity-bookmark="{{ $issue['id'] }}" aria-pressed="false" aria-label="Bookmark opportunity" title="Bookmark">
                                @include('public.partials.lucide-icon', ['name' => 'bookmark'])
                            </button>
                            <details class="tracker-menu" data-opportunity-tracker="{{ $issue['id'] }}" data-status="">
                                <summary class="tracker-summary">
                                    <span data-tracker-label>Not tracked</span>
                                    @include('public.partials.lucide-icon', ['name' => 'chevron-down'])
                                </summary>
                                <div class="tracker-options" role="listbox" aria-label="Contribution tracking status">
                                    @foreach(['' => 'Not tracked', 'interested' => 'Interested', 'investigating' => 'Investigating', 'working' => 'Working on', 'pr_submitted' => 'PR submitted', 'completed' => 'Completed'] as $value => $label)
                                        <button type="button" data-opportunity-status-set="{{ $issue['id'] }}" data-status="{{ $value }}">{{ $label }}</button>
                                    @endforeach
                                </div>
                            </details>
                        </div>
                    </header>
                    <h3 class="opportunity-title">
                        <a href="{{ $issue['html_url'] }}" rel="noreferrer">{{ $issue['title'] }}</a>
                    </h3>
                    <div class="opportunity-badge-row opportunity-labels" data-chip-list>
                        <span class="opportunity-badge-kicker">
                            @include('public.partials.lucide-icon', ['name' => 'tag'])
                            Issue labels
                        </span>
                        @forelse($visibleLabels as $label)
                            <a class="issue-label-badge{{ $labelActive($label) ? ' is-active' : '' }}" href="{{ $withValue('label', $label) }}">{{ $label }}</a>
                        @empty
                            <span class="status-badge is-unknown">No stored labels</span>
                        @endforelse
                        @foreach($overflowLabels as $label)
                            <a class="issue-label-badge is-overflow{{ $labelActive($label) ? ' is-active' : '' }}" href="{{ $withValue('label', $label) }}" @if(! $labelActive($label)) hidden @endif>{{ $label }}</a>
                        @endforeach
                        @if($overflowLabels->isNotEmpty())
                            <button type="button" class="chip-more" data-chip-more aria-expanded="false">+{{ $overflowLabels->count() }}</button>
                        @endif
                    </div>
                    <div class="opportunity-badge-row opportunity-languages" data-chip-list>
                        <span class="opportunity-badge-kicker">
                            @include('public.partials.lucide-icon', ['name' => 'code'])
                            Languages
                        </span>
                        @forelse($visibleLanguages as $language)
                            <a class="language-badge{{ $languageActive($language) ? ' is-active' : '' }}" href="{{ $withValue('language', $language) }}">{{ $language }}</a>
                        @empty
                            <span class="status-badge is-unknown">Language unknown</span>
                        @endforelse
                        @foreach($overflowLanguages as $language)
                            <a class="language-badge is-overflow{{ $languageActive($language) ? ' is-active' : '' }}" href="{{ $withValue('language', $language) }}" @if(! $languageActive($language)) hidden @endif>{{ $language }}</a>
                        @endforeach
                        @if($overflowLanguages->isNotEmpty())
                            <button type="button" class="chip-more" data-chip-more aria-expanded="false">+{{ $overflowLanguages->count() }}</button>
                        @endif
                    </div>
                    @if($topics->isNotEmpty())
                        <div class="opportunity-badge-row opportunity-topics" data-chip-list>
                            <span class="opportunity-badge-kicker">
                                @include('public.partials.lucide-icon', ['name' => 'hash'])
                                Topics
                            </span>
                            @foreach($visibleTopics as $topic)
                                <a class="tech-badge{{ in_array($topic, $activeTechnologies, true) ? ' is-active' : '' }}" href="{{ $withValue('technology', $topic) }}">{{ $topic }}</a>
                            @endforeach
                            @foreach($overflowTopics as $topic)
                                <a class="tech-badge is-overflow{{ in_array($topic, $activeTechnologies, true) ? ' is-active' : '' }}" href="{{ $withValue('technology', $topic) }}" @if(! in_array($topic, $activeTechnologies, true)) hidden @endif>{{ $topic }}</a>
                            @endforeach
                            @if($overflowTopics->isNotEmpty())
                                <button type="button" class="chip-more" data-chip-more aria-expanded="false">+{{ $overflowTopics->count() }}</button>
                            @endif
                        </div>
                    @endif
                    <dl class="opportunity-meta">
                        <div>
                            <dt>Difficulty</dt>
                            <dd>
                                <a href="{{ $quickUrl(['difficulty' => $issue['difficulty']['value']]) }}">{{ ucfirst($issue['difficulty']['value']) }}</a>
                                <span class="status-badge is-inferred">Inferred</span>
                            </dd>
                        </div>
                        <div>
                            <dt>Estimated effort</dt>
                            <dd>
                                <a href="{{ $quickUrl(['effort' => $issue['effort']['value']]) }}">{{ ucfirst($issue['effort']['value']) }}</a>
                                <span class="status-badge is-inferred">Inferred</span>
                            </dd>
                        </div>
                        <div class="opportunity-assignment">
                            <dt>Assignment</dt>
                            <dd>
                                <a href="{{ $quickUrl(['assignment' => $issue['assignment']['status']]) }}">{{ $issue['assignment']['label'] }}</a>
                                <span class="status-badge {{ $assignmentKind === 'confirmed' ? 'is-confirmed' : 'is-unknown' }}">{{ $assignmentKind === 'confirmed' ? 'Confirmed' : 'Unknown' }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt>Repository activity</dt>
                            <dd>
                                <span class="status-badge {{ ($issue['maintenance'] ?? '') === 'recent_push' ? 'is-confirmed' : (($issue['maintenance'] ?? '') === 'archived' ? 'is-stale' : 'is-unknown') }}">{{ $activityLabel }}</span>
                                @if(($issue['maintenance'] ?? '') === 'archived')
                                    <span class="visually-hidden">archived</span>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt>License</dt>
                            <dd>
                                @if($licenseLabel !== 'Unknown')
                                    <a href="{{ $quickUrl(['license' => $issue['license']]) }}">{{ $licenseLabel }}</a>
                                @else
                                    <span>Unknown</span>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt>Last verified</dt>
                            <dd>{{ $verified }}</dd>
                        </div>
                    </dl>
                    <ul class="opportunity-evidence">
                        @if(($issue['assignment']['status'] ?? '') === 'unknown')
                            <li>
                                @include('public.partials.lucide-icon', ['name' => 'info'])
                                Assignee information has not been collected.
                            </li>
                        @elseif(($issue['assignment']['status'] ?? '') === 'unassigned')
                            <li>
                                @include('public.partials.lucide-icon', ['name' => 'info'])
                                Unassigned does not mean the issue is available.
                            </li>
                        @endif
                        @if($issue['linked_pulls'] !== [])
                            <li>
                                @include('public.partials.lucide-icon', ['name' => 'info'])
                                Matching open pull requests in stored data, inferred:
                                @foreach($issue['linked_pulls'] as $pull)
                                    <a href="{{ $pull['html_url'] }}" rel="noreferrer">#{{ $pull['number'] }}</a>
                                @endforeach
                            </li>
                        @else
                            <li>
                                @include('public.partials.lucide-icon', ['name' => 'info'])
                                No matching open pull request was detected in stored data.
                            </li>
                        @endif
                    </ul>
                    <p class="opportunity-actions">
                        <a class="opportunity-action" href="{{ $issue['html_url'] }}" rel="noreferrer">
                            View issue
                            @include('public.partials.lucide-icon', ['name' => 'external-link'])
                        </a>
                        @include('public.partials.info-tip', [
                            'label' => 'About assignment and stored evidence',
                            'text' => 'Unassigned is confirmed only when GitHub reported zero assignees. It is not a claim that the issue is available. Linked pull requests are inferred from stored titles. XR Radar does not claim issues, comment, fork, or open pull requests.',
                        ])
                    </p>
                    <details class="score-breakdown">
                        <summary>
                            <span class="score-footer-value">Score: {{ $issue['score'] }}</span>
                            <span class="score-footer-toggle">
                                Score breakdown
                                @include('public.partials.lucide-icon', ['name' => 'chevron-down'])
                            </span>
                        </summary>
                        <div class="score-breakdown-body">
                            <div class="score-breakdown-inner">
                                @forelse($issue['score_components'] as $component)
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
                                <p class="hint">{{ $issue['score_note'] }}</p>
                            </div>
                        </div>
                    </details>
                </article>
            @empty
                <p class="empty">{{ ! empty($recommendation['active']) ? 'No stored opportunities match these preferences.' : 'No stored open issues match these filters.' }}</p>
            @endforelse
        </div>
        {{ $opportunities->links('public.pagination') }}
        <p class="hint">{{ $opportunities->isEmpty() ? '' : 'Linked pull requests, when shown in the score, are inferred from stored pull request titles. They are not confirmed GitHub timeline links.' }}</p>
    </section>

    <section class="panel" id="small-projects">
        <div class="surface-head">
            <h2>Small projects worth contributing to</h2>
            @include('public.partials.info-tip', [
                'label' => 'About small-project suggestions',
                'text' => 'This list uses the configurable Small active teams preset. Explanations use only stored evidence. A small repository is not assumed to welcome outside contributions.',
            ])
        </div>
        @forelse($small_projects as $row)
            <div class="lookout-row">
                <span class="lookout-project">
                    <a href="{{ route('project', $row['id']) }}"><strong>{{ $row['full_name'] }}</strong></a>
                    <small class="lookout-desc">{{ $row['explanation'] }}</small>
                </span>
                <span class="lookout-stars tabular">Impact {{ $row['impact']['total'] }}</span>
            </div>
        @empty
            <p class="empty">No stored small-team projects match the preset yet.</p>
        @endforelse
    </section>
@endsection
