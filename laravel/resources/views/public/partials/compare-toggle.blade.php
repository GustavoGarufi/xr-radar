@php
    $projectId = $project->id ?? $projectId ?? null;
    $fullName = $project->full_name ?? $fullName ?? '';
    $name = $project->name ?? $name ?? $fullName;
    $owner = $project->owner ?? $owner ?? '';
@endphp
@if($projectId)
    <button
        type="button"
        class="compare-toggle"
        data-compare-toggle
        data-project-id="{{ $projectId }}"
        data-project-name="{{ $name }}"
        data-full-name="{{ $fullName }}"
        data-owner="{{ $owner }}"
        aria-pressed="false"
        aria-label="Add {{ $fullName }} to comparison"
        title="Compare {{ $fullName }}"
    >
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M7 7h11M15 4l3 3-3 3M17 17H6M9 14l-3 3 3 3"/>
        </svg>
    </button>
@endif
