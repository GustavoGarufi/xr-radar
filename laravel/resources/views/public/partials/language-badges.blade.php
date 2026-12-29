@php
    $languages = $project->displayLanguages();
    $showAll = $showAll ?? false;
@endphp
@include('public.partials.chip-list', [
    'chips' => $languages,
    'kind' => 'language',
    'limit' => $showAll ? 4 : 3,
    'filters' => $filters ?? null,
])
