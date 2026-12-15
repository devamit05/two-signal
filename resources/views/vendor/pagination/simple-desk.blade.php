@if ($paginator->hasPages())
    <nav class="pager" aria-label="Pagination">
        @if ($paginator->onFirstPage())
            <span class="btn" style="opacity:.45">Previous</span>
        @else
            <a class="btn" href="{{ $paginator->previousPageUrl() }}">Previous</a>
        @endif

        <span class="muted" style="padding:0 0.75rem">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>

        @if ($paginator->hasMorePages())
            <a class="btn" href="{{ $paginator->nextPageUrl() }}">Next</a>
        @else
            <span class="btn" style="opacity:.45">Next</span>
        @endif
    </nav>
@endif
