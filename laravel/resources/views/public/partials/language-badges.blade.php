@php
    $languages = $project->displayLanguages();
    $showAll = $showAll ?? false;
    $shown = $showAll ? $languages : array_slice($languages, 0, 3);
    $filterQuery = collect($filters ?? request()->query())->except(['page', 'language'])->all();
@endphp
@if($shown === [])
    <span>—</span>
@else
    <span class="language-badges">
        @foreach($shown as $language)
            <a class="language-badge" href="{{ route('directory', array_merge($filterQuery, ['language' => $language])) }}">{{ $language }}</a>
        @endforeach
        @if(! $showAll && count($languages) > 3)
            <span class="language-more" title="{{ implode(', ', array_slice($languages, 3)) }}">...</span>
        @endif
    </span>
@endif
