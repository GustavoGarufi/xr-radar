@forelse($projects as $project)
    <div class="row-link compact-list-row">
        <span class="compact-list-main">
            <span class="project-name-row">
                <a href="{{ route('project', $project->id) }}"><strong>{{ $project->full_name }}</strong></a>
                @include('public.partials.compare-toggle', ['project' => $project])
            </span>
            <small class="compact-list-desc">{{ $project->description ?: 'No description provided.' }}</small>
            <small class="compact-list-desc">
                Owner:
                @if($project->ownerAccount)
                    {{ $project->ownerAccount->login }}
                @else
                    {{ $project->owner ?: '—' }}
                @endif
                ·
                @if($project->creatorAccount)
                    Original creator: {{ $project->creatorAccount->login }}
                @else
                    Original creator not established
                @endif
            </small>
        </span>
        <span class="compact-list-meta tabular">{{ radar_date($project->first_seen_at?->utc()) }}</span>
    </div>
@empty
    <p class="empty">{{ $empty }}</p>
@endforelse
