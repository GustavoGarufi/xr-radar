@php
    $topics = $project->topics->pluck('slug')->filter()->values();
@endphp
@include('public.partials.chip-list', [
    'chips' => $topics,
    'kind' => 'topic',
    'limit' => 4,
    'filters' => $filters ?? null,
])
