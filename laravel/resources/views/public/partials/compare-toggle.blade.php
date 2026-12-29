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
        @include('public.partials.lucide-icon', ['name' => 'arrow-left-right'])
    </button>
@endif
