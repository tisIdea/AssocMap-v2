<section class="inventory-content" id="cycle-harvests" data-harvest-workspace>
    <header class="inventory-heading">
        <div>
            <h3>{{ $harvestView === 'history' ? 'Harvest History' : 'Harvest Records' }}</h3>
            <p>{{ $cycle->unit?->site?->name }} · Stocked {{ $dateLabel($cycle->started_on) }}</p>
        </div>
        <div class="production-actions">
            @foreach (array_diff_key($harvestCommands, ['harvest-correct' => true]) as $mode => $label)
                <button type="button" class="workspace-button {{ $mode === 'loss' ? 'workspace-button-secondary' : '' }}"
                    data-production-open="{{ $mode }}" disabled>{{ $label }}</button>
            @endforeach
        </div>
    </header>

    <p role="status" data-harvest-status>Loading harvest totals…</p>
    <button type="button" class="workspace-button workspace-button-secondary justify-self-start" data-harvest-retry hidden>Reload totals</button>
    <dl class="inventory-metrics" aria-label="Cycle harvest totals" data-harvest-metrics hidden></dl>

    @if ($harvest['lossReported'] && $cycle->status === \App\Models\ProductionCycleStatus::Growing)
        <p class="inventory-notice inventory-warning">Production loss has been documented. The cycle remains open until a final harvest is recorded.</p>
    @elseif ($harvest['documentedLoss'])
        <p class="inventory-notice inventory-warning">Documented production loss · {{ $dateLabel($harvest['documentedLoss']->incident_on) }} · {{ $harvest['documentedLoss']->title }}</p>
    @elseif ($harvest['record'])
        <p class="inventory-notice inventory-info">Multiple partial harvests can be recorded while this cycle is Growing. A final harvest closes this cycle and releases its production unit from it.</p>
    @endif

    @if ($configuration['harvest']['showPerformance'])
        <section class="inventory-panel" aria-labelledby="harvest-comparison-title" data-harvest-comparison hidden>
            <header><h3 id="harvest-comparison-title">Harvest Schedule and Performance</h3></header>
            <dl class="admin-record-facts production-facts" data-harvest-performance></dl>
        </section>
    @endif

    @if ($harvest['history'])
        <section class="inventory-panel" aria-labelledby="harvest-records-title">
            <header class="inventory-heading">
                <h3 id="harvest-records-title">{{ $harvestView === 'history' ? 'Chronological Harvest Records' : 'Recent Harvest Records' }}</h3>
                @if ($harvestView !== 'history')
                    <a class="admin-record-name" href="{{ route($showRoute, $cycleParams + ['harvest_view' => 'history']) }}#cycle-harvests">View Harvest History</a>
                @endif
            </header>
            <div class="inventory-empty" role="status" data-harvest-history-status>Loading harvest records…</div>
            <button type="button" class="workspace-button workspace-button-secondary m-3" data-harvest-history-retry hidden>Reload records</button>
            <table class="inventory-table" aria-labelledby="harvest-records-title" data-harvest-table hidden>
                <thead><tr>
                    @foreach (['Actual harvest date', 'Harvest type', 'Quantity', 'Weight basis', 'Record status', 'Actions'] as $heading)
                        <th scope="col">{{ $heading }}</th>
                    @endforeach
                </tr></thead>
                <tbody></tbody>
            </table>
            @if ($harvestView === 'history')
                <div class="inventory-table-footer" data-harvest-pages hidden>
                    <button type="button" class="workspace-button workspace-button-secondary" data-harvest-previous>Previous</button>
                    <span data-harvest-page></span>
                    <button type="button" class="workspace-button workspace-button-secondary" data-harvest-next>Next</button>
                </div>
            @endif
        </section>

        @include('projects.harvest-detail-drawer')
    @else
        <p class="workspace-notice">You can view cycle totals and performance. Individual harvest records require harvest-history access.</p>
    @endif
</section>

@foreach ($harvestCommands as $mode => $label)
    @include('projects.harvest-editor')
@endforeach
