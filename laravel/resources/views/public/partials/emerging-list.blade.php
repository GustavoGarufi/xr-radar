@forelse($projects as $project)
    <a class="row-link compact-list-row" href="{{ route('project', $project->id) }}">
        <span class="compact-list-main">
            <strong>{{ $project->full_name }}</strong>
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
    </a>
@empty
    <p class="empty">{{ $empty }}</p>
@endforelse
