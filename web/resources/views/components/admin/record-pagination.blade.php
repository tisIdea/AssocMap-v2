@props(['records', 'label'])

@if ($records->hasPages())
    <nav class="association-pagination admin-record-pagination" aria-label="{{ $label }}">
        @if ($records->onFirstPage())
            <span aria-disabled="true">Previous</span>
        @else
            <a class="workspace-button workspace-button-secondary" href="{{ $records->previousPageUrl() }}" rel="prev">Previous</a>
        @endif
        <span>Page {{ $records->currentPage() }}@if ($records instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator) of {{ $records->lastPage() }}@endif</span>
        @if ($records->hasMorePages())
            <a class="workspace-button workspace-button-secondary" href="{{ $records->nextPageUrl() }}" rel="next">Next</a>
        @else
            <span aria-disabled="true">Next</span>
        @endif
    </nav>
@endif
