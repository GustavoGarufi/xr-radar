@extends('layouts.public')
@section('title', 'XR Radar — Directory')
@section('content')
    <section class="hero compact">
        <h1>Directory</h1>
        <p class="lede">Search public projects with a recognized SPDX license. Filters stay in the URL.</p>
    </section>

    <form class="filters" method="get" action="{{ route('directory') }}">
        <label>Search <input type="search" name="q" value="{{ $filters['q'] ?? '' }}"></label>
        <label>Topic <input type="text" name="topic" value="{{ $filters['topic'] ?? '' }}" placeholder="webxr"></label>
        <label>Language <input type="text" name="language" value="{{ $filters['language'] ?? '' }}"></label>
        <label>License <input type="text" name="license" value="{{ $filters['license'] ?? '' }}"></label>
        <label>Activity
            <select name="activity">
                <option value="">Any</option>
                <option value="recent" @selected(($filters['activity'] ?? '') === 'recent')>Pushed in 30 days</option>
                <option value="unknown" @selected(($filters['activity'] ?? '') === 'unknown')>Unknown activity</option>
            </select>
        </label>
        <label>Sort
            <select name="sort">
                <option value="first_seen" @selected(($filters['sort'] ?? 'first_seen') === 'first_seen')>First seen</option>
                <option value="pushed" @selected(($filters['sort'] ?? '') === 'pushed')>Latest push</option>
                <option value="stars" @selected(($filters['sort'] ?? '') === 'stars')>Stars</option>
            </select>
        </label>
        <button type="submit">Apply</button>
    </form>

    @if($projects->isEmpty())
        <p class="empty">No projects match these filters. Clear a filter or wait for the next collection run.</p>
    @else
        <div class="table-wrap desktop-only">
            <table>
                <thead>
                    <tr>
                        <th>Project</th>
                        <th>Language</th>
                        <th>License</th>
                        <th>Stars</th>
                        <th>Last push</th>
                        <th>First seen</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($projects as $project)
                    <tr>
                        <td>
                            <a href="{{ route('project', $project->id) }}">{{ $project->full_name }}</a>
                            @if($project->metadataIsStale()) <span class="stale">Stale</span> @endif
                        </td>
                        <td>{{ $project->language ?: '—' }}</td>
                        <td>{{ $project->license_spdx }}</td>
                        <td class="tabular">{{ $project->stars ?? '—' }}</td>
                        <td>{{ $project->pushed_at?->utc()->toDateString() ?: 'Unknown' }}</td>
                        <td>{{ $project->first_seen_at?->utc()->toDateString() }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-list mobile-only">
            @foreach($projects as $project)
                <a class="project-card" href="{{ route('project', $project->id) }}">
                    <strong>{{ $project->full_name }}</strong>
                    <span>{{ $project->description ?: 'No description provided.' }}</span>
                    <small>{{ $project->stars ?? '—' }} stars · {{ $project->license_spdx }}</small>
                </a>
            @endforeach
        </div>
        {{ $projects->links() }}
    @endif
@endsection
