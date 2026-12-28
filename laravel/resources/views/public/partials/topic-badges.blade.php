@php
    $topics = $project->topics->pluck('slug')->filter()->values();
    $filterQuery = collect($filters ?? request()->query())->except(['page', 'topic'])->all();
@endphp
@if($topics->isEmpty())
    <span>—</span>
@else
    <span class="topic-badges">
        @foreach($topics as $topic)
            <a class="topic-badge" href="{{ route('directory', array_merge($filterQuery, ['topic' => $topic])) }}">{{ $topic }}</a>
        @endforeach
    </span>
@endif
