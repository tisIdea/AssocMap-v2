@php
    $correction = $mode === 'harvest-correct';
    $report = $mode === 'loss';
    $zero = $mode === 'zero-harvest';
    $record = ! $correction && ! $report;
    $path = match ($mode) {
        'harvest-correct' => route('projects.production.cycles.harvests.correct', [$project, $cycle ?? 'CYCLE_ID', 'HARVEST_ID'], false),
        'loss' => route('projects.production.cycles.loss.store', [$project, $cycle], false),
        default => route('projects.production.cycles.harvests.store', [$project, $cycle], false),
    };
    $submitLabel = match ($mode) {
        'harvest-correct' => 'Review Correction',
        'loss' => 'Review Loss Report',
        'zero-harvest' => 'Review Zero Final Harvest',
        default => 'Save Partial Harvest',
    };
@endphp
<dialog class="inventory-dialog inventory-drawer" aria-labelledby="production-{{ $mode }}-title" data-production-editor="{{ $mode }}" data-harvest-editor>
    <header class="inventory-dialog-header">
        <div>
            <h2 id="production-{{ $mode }}-title" tabindex="-1">{{ $label }}</h2>
            @if ($cycle)<p>{{ $cycle->unit?->site?->name }} · {{ $cycle->unit?->label }} · Cycle {{ $cycle->cycle_number }}</p>@endif
        </div>
    </header>
    <form data-path="{{ $path }}" data-method="POST">
        @csrf
        <div class="inventory-dialog-body">
            <div class="inventory-notice inventory-error" tabindex="-1" role="alert" data-production-errors hidden></div>
            @if ($record)
                <p role="status" data-options-state hidden></p>
                <button type="button" class="workspace-button workspace-button-secondary justify-self-start" data-options-retry hidden>Reload harvest options</button>
            @endif
            <fieldset data-production-fields>
                @if ($report)
                    <p class="inventory-notice inventory-info">A loss report documents the incident and leaves the cycle open.</p>
                    <label>Incident title <input name="title" required maxlength="150"></label>
                    <label>Incident date <input name="incident_on" type="date" required min="{{ $cycle->started_on->toDateString() }}" max="{{ $today }}"></label>
                    <label>Description <textarea name="description" required maxlength="2000" rows="4"></textarea></label>
                @else
                    @if ($zero)
                        <input type="hidden" name="kind" value="final">
                        <input type="hidden" name="quantity" value="0">
                        <input type="hidden" name="loss_issue_id">
                        <p class="inventory-notice inventory-warning" data-linked-loss>Loading documented production loss…</p>
                        <p>Harvest type <strong>Final</strong> · Quantity <strong>0 kg</strong></p>
                    @elseif ($correction)
                        <div class="inventory-notice inventory-info">
                            <strong>Recorded harvest</strong>
                            <p data-harvest-original></p>
                            <small>Corrections are audited and retain the original recorder.</small>
                        </div>
                    @else
                        <label>Harvest type <select name="kind">
                            <option value="partial">Partial</option>
                            <option value="final">Final</option>
                        </select></label>
                        <p class="inventory-notice inventory-warning" data-final-notice hidden>
                            A final harvest closes this cycle. For zero remaining yield, document the loss and use Record Zero Final Harvest.
                        </p>
                    @endif
                    <div class="inventory-form-grid">
                        <label>{{ $correction ? 'Corrected harvest date' : 'Actual harvest date' }}
                            <input name="harvest_date" type="date" required min="{{ $cycle?->started_on?->toDateString() }}" max="{{ $today }}">
                        </label>
                        @unless ($zero)
                            <label>{{ $correction ? 'Corrected quantity (kg)' : 'Harvest quantity (kg)' }}
                                <input name="quantity" type="number" min="0.001" max="9999999999999.999" step="0.001" required>
                            </label>
                        @endunless
                    </div>
                    @if ($record && $harvest['seaweed'])
                        <label>Seaweed weight basis
                            <select name="weight_basis" required>
                                <option value="">Select weight basis</option>
                                <option value="fresh">Fresh</option>
                                <option value="dry">Dry</option>
                            </select>
                        </label>
                    @endif
                    @if ($correction)
                        <label>Correction reason <textarea name="reason" required maxlength="2000" rows="3"></textarea></label>
                    @else
                        <label>Remarks (optional) <textarea name="remarks" maxlength="2000" rows="3"></textarea></label>
                        @if ($harvest['fallback'])
                            <label>Why is the Treasurer unavailable? <textarea name="fallback_reason" required maxlength="2000" rows="2"></textarea></label>
                            @if ($harvest['foReason'])
                                <label>Why is the assigned Field Officer unavailable? <textarea name="fo_unavailable_reason" required maxlength="2000" rows="2"></textarea></label>
                            @endif
                        @endif
                    @endif
                @endif
            </fieldset>
            <section class="grid gap-3" aria-labelledby="review-{{ $mode }}" data-harvest-review hidden>
                <h3 id="review-{{ $mode }}" tabindex="-1" data-review-title></h3>
                <dl class="inventory-metrics" data-review-facts></dl>
                <p class="inventory-notice inventory-info" data-review-notice></p>
            </section>
        </div>
        <footer class="inventory-dialog-footer">
            <button type="button" class="workspace-button workspace-button-secondary" data-production-close>Cancel</button>
            <button type="button" class="workspace-button workspace-button-secondary" data-review-back hidden>Back to Edit</button>
            <button type="submit" class="workspace-button" data-production-submit>{{ $submitLabel }}</button>
        </footer>
    </form>
</dialog>
