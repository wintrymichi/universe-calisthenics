@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Pagine">
        @if ($paginator->onFirstPage())
            <span aria-disabled="true"><span>← Precedenti</span></span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev">← Precedenti</a>
        @endif

        @if (method_exists($paginator, 'lastPage'))
            <span><span>Pagina {{ $paginator->currentPage() }} di {{ $paginator->lastPage() }}</span></span>
        @endif

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next">Successivi →</a>
        @else
            <span aria-disabled="true"><span>Successivi →</span></span>
        @endif
    </nav>
@endif
