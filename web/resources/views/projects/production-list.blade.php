@php
    $active = $section === 'active';
    $list = $active ? $records['active'] : $records['history'];
    $title = $active ? 'Active Production Cycles' : 'Cycle History';
    $columns = $active
        ? ['Production Unit and Site', 'Cycle', 'Stocked Quantity', 'Stocking Date', 'Expected Harvest', 'Harvested Quantity', 'Status', 'Actions']
        : ['Production Unit and Site', 'Cycle', 'Stocking Date', 'Closure Date', 'Expected Yield', 'Actual Yield', 'Performance', 'Status', 'Actions'];
@endphp
<section class="inventory-panel" aria-labelledby="production-cycle-list">
    <header><h3 id="production-cycle-list">{{ $title }}</h3></header>
    @if ($list->isEmpty())
        <p class="inventory-empty">{{ $active ? 'No Growing cycles to display.' : 'No historical cycles to display.' }}</p>
    @else
        <table class="inventory-table" aria-labelledby="production-cycle-list">
            <thead><tr>@foreach ($columns as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($list as $record)
                    @php
                        $item = $record['cycle'];
                        $details = ['project' => $project, 'tab' => 'production', 'cycle' => $item->id] + $productionContext;
                        $performance = $record['performance'];
                        $fields = $active ? [
                            'Cycle' => $item->cycle_number,
                            'Stocked Quantity' => number_format($item->stocked_count).' '.$countUnit,
                            'Stocking Date' => $item->started_on->format('M j, Y'),
                            'Expected Harvest' => $dateLabel($record['date']),
                            'Harvested Quantity' => $formatKg($performance['total_kg']),
                        ] : [
                            'Cycle' => $item->cycle_number,
                            'Stocking Date' => $item->started_on->format('M j, Y'),
                            'Closure Date' => $dateLabel($performance['final_harvest_date'] ?? $performance['loss_closed_on'] ?? null),
                            'Expected Yield' => $item->expected_kg === null ? 'No Estimate' : $formatKg($item->expected_kg),
                            'Actual Yield' => $performance ? $formatKg($performance['total_kg']) : 'Unavailable',
                            'Performance' => $performance
                                ? implode(' · ', array_filter([$performance['performance'] ?? ($item->expected_kg === null ? 'No Estimate' : null),
                                    $performance['timing'] ?? ($item->expected_harvest_on === null && $performance['performance'] !== 'Total Production Loss' ? 'No Schedule' : null)]))
                                : 'Unavailable',
                        ];
                    @endphp
                    <tr>
                        <th scope="row">{{ $item->unit?->label ?? 'Unit unavailable' }}
                            <small>{{ $item->unit?->site?->name ?? 'Site unavailable' }}</small>
                            <small>{{ $seaweed ? 'Planting Density' : 'Stocking Density' }} · {{ $record['density'] }}</small>
                            <small>{{ $fundingLabels[$item->funding_source?->value] ?? '' }}</small>
                        </th>
                        @foreach ($fields as $label => $value)
                            <td><span class="inventory-mobile-label">{{ $label }}</span>{{ $value }}</td>
                        @endforeach
                        <td><span class="inventory-mobile-label">Status</span><span class="inventory-badge" data-status="{{ $item->status->value }}">{{ Str::headline($item->status->value) }}</span>
                            @if ($item->pending_loss)<small>Pending Loss Verification</small>@elseif ($item->loss_closed_on)<small>Confirmed remaining loss</small>@endif
                        </td>
                        <td><div class="inventory-actions">
                            <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, $details) }}">View Details</a>
                            @if ($active && $records['recordHarvest'])
                                <a class="workspace-button" href="{{ route($showRoute, $details + ['record_harvest' => 1]) }}#cycle-harvests">Record Harvest</a>
                            @elseif (! $active && $records['canHistory'] && $performance)
                                <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, $details + ['harvest_view' => 'history']) }}#cycle-harvests">View Harvest History</a>
                            @endif
                        </div></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    @if ($list->hasPages() || $list->currentPage() > 1)
        <div class="inventory-table-footer"><x-admin.record-pagination :records="$list" :label="$title" /></div>
    @endif
</section>
