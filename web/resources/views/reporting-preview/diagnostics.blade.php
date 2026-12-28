<div class="rp-page-heading"><h2>Explore changes</h2><span>Compare recorded results</span></div>
<p class="rp-inline-note">Use these comparisons to investigate differences. They do not establish why a change occurred.</p>
<div class="rp-prediction-grid">
    <section class="rp-panel rp-accent-blue">
        <h2 class="rp-panel-title">Production and estimates</h2>
        <div class="rp-panel-content">
            <div class="rp-comparison"><div><span>Actual fresh harvest · kg</span><strong>{{ $format($data['metrics']['harvested_kg'], 2) }}</strong></div><div><span>Original estimate · kg, basis unspecified</span><strong>{{ $format($data['metrics']['target_kg'], 2) }}</strong></div></div>
            <p class="rp-inline-note">Actuals use harvest dates; estimates use expected harvest dates. They may cover different cycles and the estimate has no recorded weight basis, so a variance is unavailable.</p>
            <a href="{{ $link(['tab' => 'reports', 'report' => 'production']) }}">View production report →</a>
        </div>
    </section>
    <section class="rp-panel rp-accent-green">
        <h2 class="rp-panel-title">Sales and expenses</h2>
        <div class="rp-panel-content">
            <div class="rp-comparison"><div><span>Verified gross sales · PHP</span><strong>{{ $format($data['metrics']['gross_revenue'], 2) }}</strong></div><div><span>Verified expenses · PHP</span><strong>{{ $format($data['metrics']['expenses'], 2) }}</strong></div></div>
            <p class="rp-inline-note">Review recorded transactions and compare periods using the date filters.</p>
            <a href="{{ $link(['tab' => 'reports', 'report' => 'revenue']) }}">View sales report →</a>
        </div>
    </section>
    <section class="rp-panel rp-accent-amber">
        <h2 class="rp-panel-title">Inputs and deliveries</h2>
        <div class="rp-panel-content"><p>Examine approved quantities, corrected receipts and outstanding balances.</p><a href="{{ $link(['tab' => 'reports', 'report' => 'deliveries']) }}">View delivery report →</a></div>
    </section>
    <section class="rp-panel rp-accent-red">
        <h2 class="rp-panel-title">Issues and resolution</h2>
        <div class="rp-panel-content"><p>Review issue severity, status and recorded resolution times.</p><a href="{{ $link(['tab' => 'reports', 'report' => 'issues']) }}">View issues report →</a></div>
    </section>
</div>
