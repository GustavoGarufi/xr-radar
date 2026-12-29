@php
    $chips = collect($chips ?? [])->filter()->values();
    $limit = $limit ?? 4;
    $kind = $kind ?? 'topic';
    $filterQuery = collect($filters ?? request()->query())->except(['page', $kind === 'language' ? 'language' : 'topic'])->all();
    $routeName = $routeName ?? 'directory';
    $param = $kind === 'language' ? 'language' : 'topic';
@endphp
@if($chips->isEmpty())
    <span>—</span>
@else
    <span class="chip-list" data-chip-list>
        @foreach($chips as $index => $chip)
            <a
                class="{{ $kind === 'language' ? 'language-badge' : 'topic-badge' }}{{ $index >= $limit ? ' is-overflow' : '' }}"
                href="{{ route($routeName, array_merge($filterQuery, [$param => $chip])) }}"
                @if($index >= $limit) hidden @endif
            >{{ $chip }}</a>
        @endforeach
        @if($chips->count() > $limit)
            <button type="button" class="chip-more" data-chip-more aria-expanded="false">+{{ $chips->count() - $limit }}</button>
        @endif
    </span>
@endif
