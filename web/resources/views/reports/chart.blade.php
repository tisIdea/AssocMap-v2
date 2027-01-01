@if (count($rows) === 0)
    <p class="rp-empty">No records match the selected filters.</p>
@else
    <div class="rp-chart" data-chart="{{ $kind ?? 'bar' }}">
        <div class="rp-legend">
            @foreach ($columns as [$label, $tone])
                <span><i class="rp-swatch rp-{{ $tone }}"></i>{{ $label }}</span>
            @endforeach
        </div>
        <div class="rp-plot">
            <canvas hidden tabindex="0" role="img" aria-label="{{ $title }}. Use arrow keys to inspect values."></canvas>
            <output class="rp-tip" hidden aria-live="polite"></output>
        </div>
        <details class="rp-chart-details" open>
            <summary>Chart data<span class="workspace-sr-only"> for {{ $title }}</span></summary>
            <div class="rp-table-region" tabindex="0" role="region" aria-label="{{ $title }}">
                <table class="rp-table" data-chart-table>
                    <thead>
                        <tr>
                            <th scope="col">Period</th>
                            @foreach ($columns as [$label, $tone])
                                <th scope="col" class="rp-number" data-series="{{ $tone }}">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <th scope="row">{{ $row['period'] }}</th>
                                @foreach ($columns as $column => $definition)
                                    <td class="rp-number" data-value="{{ $row[$column] ?? '' }}">{{ $row[$column] ?? 'Unavailable' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    </div>
@endif
