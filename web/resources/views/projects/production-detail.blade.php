<section class="inventory-panel" aria-labelledby="cycle-information">
    <header><h3 id="cycle-information">Cycle Information</h3></header>
    <dl class="admin-record-facts production-facts">
        @foreach ($facts as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value ?? 'Unavailable' }}</dd></div>@endforeach
    </dl>
</section>

@foreach ($records['blocked'] as $reason)
    <p class="inventory-notice inventory-warning">{{ $reason }}</p>
@endforeach

<section class="inventory-panel" aria-labelledby="production-forecast">
    <header><h3 id="production-forecast">Production Forecast</h3><p>Estimated values for planning. Actual harvest is recorded separately.</p></header>
    <dl class="inventory-metrics production-facts">
        @foreach ($forecast as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach
    </dl>
    @if ($cycle->adjusted_at)
        <details class="production-facts">
            <summary>Original recorded forecast</summary>
            <dl class="admin-record-facts mt-3">
                <div><dt>Expected survival</dt><dd>{{ $percent($cycle->survival_fraction) }}</dd></div>
                <div><dt>Expected average weight</dt><dd>{{ $kgLabel($cycle->expected_kg_each) }}</dd></div>
                <div><dt>Culture duration</dt><dd>{{ $cycle->culture_duration_days ? $cycle->culture_duration_days.' days' : 'Unavailable' }}</dd></div>
                <div><dt>Expected harvest quantity</dt><dd>{{ $kgLabel($cycle->expected_kg) }}</dd></div>
                <div><dt>Expected harvest date</dt><dd>{{ $dateLabel($cycle->expected_harvest_on) }}</dd></div>
            </dl>
        </details>
    @endif
</section>

@if ($records['monitor'])
    <section class="inventory-panel" id="production-monitoring" aria-labelledby="monitoring-title"
        data-monitoring data-started="{{ $cycle->started_on->toDateString() }}" data-duration="{{ $duration }}"
        data-growing="{{ $cycle->status === \App\Models\ProductionCycleStatus::Growing ? 'yes' : 'no' }}">
        <header><h3 id="monitoring-title">Production Monitoring</h3></header>
        <div class="production-facts grid gap-3">
            <p role="status" data-monitor-status>Loading schedule…</p>
            <button type="button" class="workspace-button workspace-button-secondary justify-self-start" data-monitor-retry hidden>Reload monitoring</button>
            <div class="inventory-progress" data-monitor-progress hidden>
                <label for="culture-duration">Elapsed Culture Duration</label>
                <small data-monitor-caption></small>
                <progress id="culture-duration"></progress>
                <small>Elapsed calendar time from stocking.</small>
            </div>
        </div>
    </section>
@endif
