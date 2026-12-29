@if ($paginator->hasPages())
    @php
        $current = $paginator->currentPage();
        $last = $paginator->lastPage();
        $window = 5;
        if ($last <= $window) {
            $start = 1;
            $end = $last;
        } else {
            $start = max(1, $current - 2);
            $end = min($last, $start + $window - 1);
            $start = max(1, $end - $window + 1);
        }
    @endphp
    <nav class="pager" role="navigation" aria-label="Directory pages">
        @if ($paginator->onFirstPage())
            <span class="pager-btn is-disabled" aria-disabled="true" aria-label="First"><span aria-hidden="true">«</span></span>
            <span class="pager-btn is-disabled" aria-disabled="true" aria-label="Previous"><span aria-hidden="true">‹</span></span>
        @else
            <a class="pager-btn" href="{{ $paginator->url(1) }}" aria-label="First"><span aria-hidden="true">«</span></a>
            <a class="pager-btn" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous"><span aria-hidden="true">‹</span></a>
        @endif

        @for ($page = $start; $page <= $end; $page++)
            @if ($page == $current)
                <span class="pager-btn is-current" aria-current="page">{{ $page }}</span>
            @else
                <a class="pager-btn" href="{{ $paginator->url($page) }}" aria-label="Go to page {{ $page }}">{{ $page }}</a>
            @endif
        @endfor

        @if ($paginator->hasMorePages())
            <a class="pager-btn" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next"><span aria-hidden="true">›</span></a>
            <a class="pager-btn" href="{{ $paginator->url($last) }}" aria-label="Last"><span aria-hidden="true">»</span></a>
        @else
            <span class="pager-btn is-disabled" aria-disabled="true" aria-label="Next"><span aria-hidden="true">›</span></span>
            <span class="pager-btn is-disabled" aria-disabled="true" aria-label="Last"><span aria-hidden="true">»</span></span>
        @endif
    </nav>
@endif
