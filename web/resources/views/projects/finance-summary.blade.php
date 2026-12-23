<section class="inventory-panel" aria-labelledby="cycle-finance-heading">
    <header class="inventory-heading">
        <div>
            <h3 id="cycle-finance-heading">Cycle Financial Summary</h3>
            <p>{{ $scope($financeCycle) }}</p>
        </div>
        <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, $projectFinanceParams + ['finance_cycle' => $financeCycle->id]) }}">Open Financial Records</a>
    </header>
    <dl class="inventory-metrics production-facts">
        <div><dt>Harvested physical stock</dt><dd>{{ $kg($summary['total_kg']) }}</dd></div>
        @if ($summary['gross'] !== null)
            <div><dt>Verified gross</dt><dd>{{ $money($summary['gross']) }}</dd></div>
        @endif
        <div><dt>Verified cycle expenses</dt><dd>{{ $money($summary['expenses']) }}</dd></div>
        @if ($summary['net'] !== null)
            <div><dt>Estimated cycle net</dt><dd>{{ $money($summary['net']) }}</dd></div>
        @endif
    </dl>
    @if ($summary['income_status'])
        <p class="production-facts">{{ $summary['income_status'] }}</p>
    @endif
    <details class="production-facts" open>
        <summary>Harvest stock allocation</summary>
        <dl class="admin-record-facts mt-3">
            @forelse ($summary['allocations'] as $allocation)
                <div>
                    <dt>{{ Str::headline($allocation['kind']) }} · {{ $date($allocation['date']) }} · {{ $kg($allocation['total']) }}</dt>
                    <dd>{{ $kg($allocation['available']) }} available</dd>
                    <dd>{{ $kg($allocation['sold']) }} reserved for sale · {{ $kg($allocation['used']) }} reserved for use</dd>
                </div>
            @empty
                <div><dt>No effective harvests recorded.</dt></div>
            @endforelse
        </dl>
    </details>
</section>
