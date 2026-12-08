@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Pagination">
        @if ($paginator->onFirstPage())
            <span class="btn btn-secondary btn-sm" aria-disabled="true">‹</span>
        @else
            <a class="btn btn-secondary btn-sm" href="{{ $paginator->previousPageUrl() }}" rel="prev">‹</a>
        @endif

        @if (method_exists($paginator, 'lastPage'))
            <span class="muted small">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
        @endif

        @if ($paginator->hasMorePages())
            <a class="btn btn-secondary btn-sm" href="{{ $paginator->nextPageUrl() }}" rel="next">›</a>
        @else
            <span class="btn btn-secondary btn-sm" aria-disabled="true">›</span>
        @endif
    </nav>
@endif
