<div data-report-section>
    <div class="rp-table-region" tabindex="0" aria-label="{{ $section['title'] }} records">
        <table class="rp-table" data-paginated-table>
            <thead><tr>@foreach($section['columns'] as $column => $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse($section['rows'] as $row)
                    <tr>@foreach($section['columns'] as $column => $label)<td>{{ $row[$column] ?? '—' }}</td>@endforeach</tr>
                @empty<tr><td colspan="{{ count($section['columns']) }}">No records match these filters.</td></tr>@endforelse
            </tbody>
        </table>
    </div>
    @if(count($section['rows']) > 15)
        <div class="rp-pagination" data-pagination><button class="rp-btn" type="button" data-page-prev>Previous</button><span data-page-status></span><button class="rp-btn" type="button" data-page-next>Next</button></div>
    @endif
</div>
