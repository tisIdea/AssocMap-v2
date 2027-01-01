<section class="rp-panel">
    <h3><a class="rp-panel-link" href="{{ $destination }}">{{ $title }}</a></h3>
    @include('reports.chart', ['kind' => $kind ?? 'line'])
    @if (count($rows) === 1)
        <p class="rp-hint">Select a wider date range to compare periods.</p>
    @elseif (count($rows) > 1)
        <p class="rp-hint">Up to 24 periods ending with the latest entry. Gaps indicate missing records.</p>
    @endif
</section>
