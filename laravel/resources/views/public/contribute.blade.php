@extends('layouts.public')
@section('title', 'XR Radar — Contribute')
@section('content')
    <section class="hero compact">
        <p class="eyebrow">Directory</p>
        <h1>Contribute</h1>
        <p class="lede">Open issues across the public catalog whose stored GitHub labels match contribution variations. Pull requests are excluded. Preferences, bookmarks, and tracker status stay in this browser and never change GitHub.</p>
    </section>

    <div class="surface-head">
        <h2>Your preferences</h2>
        @include('public.partials.info-tip', [
            'label' => 'About local contribution preferences',
            'text' => 'Languages, technologies, hardware, difficulty, and contribution types are stored in this browser. Recommended for you uses those preferences against stored issues. Bookmarks and tracker statuses stay local. XR Radar does not claim issues, comment, fork, or open pull requests.',
        ])
    </div>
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
        <a href="{{ route('contribute', ['recommended' => 1]) }}" data-contribute-recommended>Recommended for you</a>
    </form>
    <p class="hint" data-contribute-pref-note>Preferences stay in this browser.</p>
    @if(! empty($recommendation['notes']))
        @foreach($recommendation['notes'] as $note)
            <p class="hint" data-contribute-recommendation-note>{{ $note }}</p>
        @endforeach
    @endif

    <section class="panel">
        <div class="surface-head">
            <h2>Filters</h2>
            @include('public.partials.info-tip', [
                'label' => 'About contribution filters',
                'text' => 'Filters query stored issues. They do not call GitHub. Difficulty and effort are inferred from labels and labeled as inferred. Assignment unknown means the assignee list has not been collected. Unassigned is confirmed only when GitHub reported zero assignees, and it is not treated as available.',
            ])
        </div>
        <form class="filters" method="get" action="{{ route('contribute') }}">
            <label>Search <input type="search" name="q" value="{{ $filters['q'] ?? '' }}"></label>
            <label>Language <input type="text" name="language" value="{{ $filters['language'] ?? '' }}"></label>
            <label>Technology <input type="text" name="technology" value="{{ $filters['technology'] ?? '' }}"></label>
            <label>Type
                <select name="type">
                    <option value="">Any</option>
                    @foreach(['beginner' => 'Beginner', 'help_wanted' => 'Help wanted', 'documentation' => 'Documentation', 'testing' => 'Testing', 'bug' => 'Bug'] as $value => $label)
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
    </section>

    <section class="panel" data-contribute-list>
        <div class="surface-head">
            <h2>Open opportunities</h2>
            @include('public.partials.info-tip', [
                'label' => 'About the opportunity score',
                'text' => 'The score adds stored invitation labels, confirmed assignment, inferred competing pull requests, recent pushes, stored close times, stored external merges, and title length. Missing evidence stays unscored. The score is an estimate, not a claim that an issue is available.',
            ])
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Issue</th>
                        <th>Repository</th>
                        <th>Labels</th>
                        <th>Assignment</th>
                        <th>Comments</th>
                        <th>Score</th>
                        <th>Local</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($opportunities as $issue)
                    <tr data-opportunity-id="{{ $issue['id'] }}" data-languages="{{ implode(',', $issue['languages']) }}" data-topics="{{ implode(',', $issue['topics']) }}" data-types="{{ implode(',', $issue['types']) }}" data-difficulty="{{ $issue['difficulty']['value'] }}" data-score="{{ $issue['score'] }}">
                        <td>
                            <a href="{{ $issue['html_url'] }}" rel="noreferrer">#{{ $issue['number'] }} {{ $issue['title'] }}</a>
                            <small class="hint">Difficulty {{ $issue['difficulty']['value'] }} ({{ $issue['difficulty']['kind'] }}). Effort {{ $issue['effort']['value'] }} ({{ $issue['effort']['kind'] }}). Last verified {{ $issue['verified_at'] ?: 'unknown' }}.
                                @if($issue['linked_pulls'] !== [])
                                    Linked pull requests, inferred:
                                    @foreach($issue['linked_pulls'] as $pull)
                                        <a href="{{ $pull['html_url'] }}" rel="noreferrer">#{{ $pull['number'] }}</a>
                                    @endforeach
                                @else
                                    No stored open pull request title mentioned this issue.
                                @endif
                            </small>
                        </td>
                        <td><a href="{{ $issue['project_href'] }}">{{ $issue['project_name'] }}</a><br><small>{{ $issue['language'] ?: 'Language unknown' }} · {{ $issue['license'] ?: '—' }} · {{ $issue['maintenance'] }}</small></td>
                        <td>{{ implode(', ', $issue['labels']) }}</td>
                        <td>{{ $issue['assignment']['label'] }}</td>
                        <td class="tabular">{{ $issue['comment_count'] === null ? '—' : $issue['comment_count'] }}</td>
                        <td class="tabular">
                            {{ $issue['score'] }}
                            <details>
                                <summary>Why</summary>
                                <ul>
                                    @foreach($issue['score_components'] as $component)
                                        <li>{{ $component['name'] }}: {{ $component['value'] }}. {{ $component['evidence'] }}</li>
                                    @endforeach
                                </ul>
                            </details>
                        </td>
                        <td>
                            <button type="button" data-opportunity-bookmark="{{ $issue['id'] }}">Bookmark</button>
                            <label class="hint">Tracker
                                <select data-opportunity-status="{{ $issue['id'] }}">
                                    <option value="">None</option>
                                    @foreach(['interested' => 'Interested', 'investigating' => 'Investigating', 'working' => 'Working on', 'pr_submitted' => 'PR submitted', 'completed' => 'Completed'] as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7">{{ ! empty($recommendation['active']) ? 'No stored opportunities match these preferences.' : 'No stored open issues match these filters.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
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
