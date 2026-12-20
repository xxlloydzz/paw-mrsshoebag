@if ($paginator->hasPages())
    <nav class="mt-6 flex flex-wrap items-center gap-2" aria-label="Halaman">
        @if ($paginator->onFirstPage())
            <span class="pill" aria-disabled="true">Sebelumnya</span>
        @else
            <a class="pill" href="{{ $paginator->previousPageUrl() }}" rel="prev">Sebelumnya</a>
        @endif
        <span class="px-2 text-sm text-muted">Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())
            <a class="pill" href="{{ $paginator->nextPageUrl() }}" rel="next">Berikutnya</a>
        @else
            <span class="pill" aria-disabled="true">Berikutnya</span>
        @endif
    </nav>
@endif
