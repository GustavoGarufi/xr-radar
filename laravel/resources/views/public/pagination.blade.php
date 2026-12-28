@if ($paginator->hasPages())
    <nav class="pager" role="navigation" aria-label="Directory pages">
        @if ($paginator->onFirstPage())
            <span class="pager-btn is-disabled" aria-disabled="true">First</span>
            <span class="pager-btn is-disabled" aria-disabled="true">Previous</span>
        @else
            <a class="pager-btn" href="{{ $paginator->url(1) }}">First</a>
            <a class="pager-btn" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="pager-ellipsis" aria-hidden="true">{{ $element }}</span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="pager-btn is-current" aria-current="page">{{ $page }}</span>
                    @else
                        <a class="pager-btn" href="{{ $url }}" aria-label="Go to page {{ $page }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a class="pager-btn" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>
            <a class="pager-btn" href="{{ $paginator->url($paginator->lastPage()) }}">Last</a>
        @else
            <span class="pager-btn is-disabled" aria-disabled="true">Next</span>
            <span class="pager-btn is-disabled" aria-disabled="true">Last</span>
        @endif
    </nav>
@endif
