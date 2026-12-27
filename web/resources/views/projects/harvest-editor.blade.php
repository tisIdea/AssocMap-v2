@php
    $correction = $mode === 'harvest-correct';
    $report = $mode === 'loss';
    $review = str_starts_with($mode, 'loss-');
    $action = $review ? substr($mode, 5) : null;
    $record = $mode === 'harvest';
    $path = $review ? route('projects.production.cycles.loss.action', [$project, $cycle, $action], false) : match ($mode) {
        'harvest-correct' => route('projects.production.cycles.harvests.correct', [$project, $cycle ?? 'CYCLE_ID', 'HARVEST_ID'], false),
        'loss' => route('projects.production.cycles.loss.store', [$project, $cycle], false),
        default => route('projects.production.cycles.harvests.store', [$project, $cycle], false),
    };
    $submitLabel = match ($mode) {
        'harvest-correct' => 'Review Correction',
        'loss' => 'Review Loss Report',
        default => $review ? 'Review decision' : 'Save Partial Harvest',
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
                @if ($review)
                    <input type="hidden" name="version" value="{{ $cycle->loss_version ?? $cycle->id }}">
                    @if ($action !== 'direct')
                        <input type="hidden" name="issue_id" value="{{ $harvest['loss']->id }}">
                        <p>{{ $harvest['loss']->title }} · {{ $harvest['loss']->description }}</p>
                    @endif
                    @if (in_array($action, ['confirm', 'direct'], true))
                        <input type="hidden" name="reviewed_kg" value="{{ $harvest['yieldKg'] }}">
                        <p class="inventory-notice inventory-warning">Confirm that all remaining stock was lost. The cycle will close as {{ $harvest['yieldKg'] === '0.000' ? 'Lost' : 'Completed' }} with {{ $harvest['yieldKg'] }} kg harvested.</p>
                    @endif
                @endif
                @if ($report || $review)
                    @if ($report || $action === 'resubmit')
                        <p class="inventory-notice inventory-info">Report only the loss of all remaining stock. The cycle stays Growing during verification.</p>
                        <label>Incident title <input name="title" required maxlength="150" value="{{ $report ? '' : $harvest['loss']->title }}"></label>
                        <label>Description <textarea name="description" required maxlength="2000" rows="4">{{ $report ? '' : $harvest['loss']->description }}</textarea></label>
                    @endif
                    @if ($report || in_array($action, ['resubmit', 'direct'], true))
                        <label>Incident date <input name="incident_on" type="date" required min="{{ $cycle->started_on->toDateString() }}" max="{{ $today }}" value="{{ $action === 'resubmit' ? $harvest['loss']->incident_on->toDateString() : '' }}"></label>
                    @endif
                    @if ($review)
                        <label>{{ $action === 'direct' ? 'On-site findings' : 'Reason' }} <textarea name="reason" required maxlength="2000" rows="3"></textarea></label>
                    @endif
                @else
                    @if ($correction)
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
                            A final harvest closes this cycle. Any unresolved loss report will be superseded. Report a loss separately if no stock was harvested.
                        </p>
                    @endif
                    <div class="inventory-form-grid">
                        <label>{{ $correction ? 'Corrected harvest date' : 'Actual harvest date' }}
                            <input name="harvest_date" type="date" required min="{{ $cycle?->started_on?->toDateString() }}" max="{{ $today }}">
                        </label>
                            <label>{{ $correction ? 'Corrected quantity (kg)' : 'Harvest quantity (kg)' }}
                                <input name="quantity" type="number" min="0.001" max="9999999999999.999" step="0.001" required>
                            </label>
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
