@php
    $series = $series ?? ['actual' => ['Recorded actual', 'actual']];
    $chartRows = collect($rows)->values();
@endphp
@if($chartRows->isEmpty())
    <p class="rp-empty">No records match the selected filters.</p>
@else
    <div class="rp-chart" data-chart="{{ $kind ?? 'bar' }}" data-unit="{{ $unit ?? '' }}">
        <canvas aria-hidden="true"></canvas>
        <div class="rp-chart-legend rp-legend">
            @foreach($series as $column => [$label, $tone])<span><i class="rp-swatch rp-{{ $tone }}"></i>{{ $label }}</span>@endforeach
        </div>
        <details class="rp-chart-details">
            <summary>Chart data</summary>
            <div class="rp-table-region" tabindex="0">
                <table class="rp-table" data-chart-table>
                    <thead><tr><th scope="col">{{ $axisLabel ?? 'Period' }}</th>@foreach($series as $column => [$label, $tone])<th scope="col" data-series="{{ $tone }}">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach($chartRows as $row)
                            <tr><th scope="row">{{ $row[$axis ?? 'period'] }}</th>@foreach($series as $column => [$label, $tone])<td data-value="{{ $row[$column] ?? '' }}">{{ $format($row[$column] ?? null, 2) }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    </div>
@endif
