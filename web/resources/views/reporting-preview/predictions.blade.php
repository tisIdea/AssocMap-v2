@php
    $predictionText = [
        'yield' => ['Estimate fresh harvest kilograms at cycle completion for eligible cycles. Dry, mixed and unknown-basis outcomes are excluded.', 'Harvest forecast', 'Prediction interval'],
        'delay' => ['Estimate the probability of a final harvest after its original expected date.', 'Delay probability', 'Model validation'],
        'revenue' => ['Estimate the next calendar month’s verified gross sales.', 'Revenue forecast', 'Prediction interval'],
        'issues' => ['Estimate the probability of an official issue remaining unresolved 14 days after reporting. Threshold pending confirmation.', 'Unresolved probability', 'Model validation'],
    ];
@endphp
<div class="rp-page-heading"><h2>Future outlook</h2><span>Forecast readiness</span></div>
<div class="rp-banner"><strong>Operational forecasts unavailable</strong><span>Operational training and validation require representative historical outcomes.</span></div>
@if($demoVerified)
    <p class="rp-inline-note">Model reload check passed for all four targets.</p>
@else
    <p class="rp-inline-note">Saved model reload check unavailable.</p>
@endif
<p class="rp-inline-note">Readiness uses available history in scope through the selected end date.</p>
<p class="rp-inline-note">Proposed screening rules for later real-data review: at least 80 training and 20 held-out outcomes; each classification split needs both outcomes (at least 10 per class in training and 5 per class in the holdout). Regression MAE and classification Brier score should each be at least 10% lower than their baseline; proposed classification precision is at least 50% and recall at least 70%. These provisional thresholds require domain-owner approval and are not proof of accuracy or permission to release a model.</p>
<p class="rp-inline-note">The yield sample excludes dry, mixed and unknown-basis positive harvests. Its results would not represent all harvests and must be checked for selection bias.</p>
<div class="rp-prediction-grid">
    @foreach($data['readiness'] as $key => $readiness)
        @php($description = $predictionText[$key])
        @php($evaluation = $readiness['evaluation'] ?? null)
        <section class="rp-panel rp-accent-purple">
            <h2 class="rp-panel-title">{{ $readiness['label'] }} <span class="rp-badge">Unavailable</span></h2>
            <div class="rp-panel-content rp-prediction-content">
                <p>{{ $description[0] }}</p>
                <div class="rp-readiness"><strong>{{ $format($readiness['eligible']) }}</strong><span>Eligible records</span></div>
                <div class="rp-banner rp-small">
                    @if($evaluation === null || $evaluation['status'] === 'runtime_unavailable')
                        <strong>Evaluation unavailable</strong><span>Check the local Python reporting runtime and retry.</span>
                    @elseif($evaluation['status'] === 'evaluated_synthetic')
                        <strong>Synthetic evaluation completed</strong><span>{{ $evaluation['train'] }} training rows and {{ $evaluation['test'] }} held-out rows. This check does not measure real-world accuracy.</span>
                    @else
                        <strong>Insufficient eligible history for evaluation</strong><span>A chronological training and held-out sample is required.</span>
                    @endif
                </div>
                @if(($evaluation['status'] ?? null) === 'evaluated_synthetic')
                    <details class="rp-chart-details">
                        <summary>Synthetic evaluation metrics</summary>
                        <div class="rp-table-region" tabindex="0">
                            <table class="rp-table">
                                <thead><tr><th scope="col">Metric</th><th scope="col">Baseline</th><th scope="col">Candidate</th></tr></thead>
                                <tbody>@foreach($evaluation['candidate'] as $metric => $value)
                                    <tr><th scope="row">{{ str_replace('_', ' ', ucfirst($metric)) }}</th><td>{{ $format($evaluation['baseline'][$metric] ?? null, 3) }}</td><td>{{ $format($value, 3) }}</td></tr>
                                @endforeach</tbody>
                            </table>
                        </div>
                        <p class="rp-inline-note">Synthetic data only; these figures are not operational accuracy.</p>
                    </details>
                @endif
                <dl class="rp-prediction-metrics"><div><dt>{{ $description[1] }}</dt><dd>Unavailable</dd></div><div><dt>{{ $description[2] }}</dt><dd>Unavailable</dd></div></dl>
                <h3 class="rp-subtitle">Required data and validation</h3>
                @if(is_array($readiness['missing']))<ul class="rp-missing">@foreach($readiness['missing'] as $item)<li>{{ $item }}</li>@endforeach</ul>@else<p class="rp-muted">{{ $readiness['missing'] }}</p>@endif
            </div>
        </section>
    @endforeach
</div>
