@php
    $start = in_array($mode, ['stock', 'register'], true);
    $forecastMode = in_array($mode, ['defaults', 'adjust'], true);
    $path = match ($mode) {
        'dimensions' => route('projects.production.cycles.dimensions', [$project,$cycle], false),
        'stock' => route('projects.production.stock', [$project, 'UNIT_ID'], false),
        'register' => route('projects.production.register', [$project, 'UNIT_ID'], false),
        'defaults' => route('projects.production.defaults.save', $project, false),
        'adjust' => route('projects.production.cycles.adjust', [$project, $cycle], false),
        'correct' => route('projects.production.stocking.correct', [$project, $cycle], false),
        'void' => route('projects.production.stocking.void', [$project, $cycle], false),
    };
    $method = match ($mode) { 'defaults' => 'PUT', 'adjust' => 'PATCH', default => 'POST' };
    $submitLabel = match ($mode) {
        'dimensions' => 'Verify Dimensions', 'stock' => 'Start New Cycle', 'register' => 'Register Cycle', 'defaults' => 'Save Defaults',
        'adjust' => 'Save Adjustment', 'correct' => 'Confirm Correction', 'void' => 'Void Stocking Record',
    };
@endphp
<dialog class="inventory-dialog {{ $start ? 'inventory-drawer' : 'production-modal' }}" data-production-editor="{{ $mode }}" aria-labelledby="production-{{ $mode }}-title">
    <header class="inventory-dialog-header">
        <div><h2 id="production-{{ $mode }}-title" tabindex="-1">{{ $label }}</h2>
            @if ($start)
                <p>{{ $mode === 'register' ? 'Record production that began before registration in AssocMap.' : 'Allocate received material to an available Ready unit.' }}</p>
            @elseif ($cycle)
                <p>{{ $cycle->unit?->label ?? 'Production unit' }} · Cycle {{ $cycle->cycle_number }} · {{ $dateLabel($cycle->started_on) }}</p>
            @else
                <p>{{ $project->commodity?->name }} · {{ $project->production_system }}</p>
            @endif
        </div>
    </header>
    <form data-path="{{ $path }}" data-method="{{ $method }}">
        @csrf
        <div class="inventory-dialog-body">
            <div class="inventory-notice inventory-error" tabindex="-1" role="alert" data-production-errors hidden></div>
            @if ($start || $mode === 'defaults')
                <p role="status" data-options-state hidden></p>
                <button type="button" class="workspace-button workspace-button-secondary justify-self-start" data-options-retry hidden>Reload options</button>
            @endif
            <fieldset data-production-fields>
                @if ($start)
                    @if ($mode === 'register')
                        <p class="inventory-notice inventory-info">Inventory is deducted when an eligible input is linked. Registered existing cycles are excluded from SAAD delivery accomplishment.</p>
                    @endif
                    <fieldset class="production-form-section">
                        <legend>Production Unit</legend>
                        <p>{{ $project->commodity?->name }} · {{ $project->production_system }}</p>
                        @if ($startOptions['sites']->isEmpty())
                            <p class="inventory-notice inventory-info">No production sites are available. Ask the assigned Field Officer to check Sites &amp; Units.</p>
                        @endif
                        <div class="inventory-form-grid">
                            <label>Production site <select data-site required>
                                <option value="">Select a site</option>
                                @foreach ($startOptions['sites'] as $site)
                                    <option value="{{ $site->id }}" data-condition="{{ $site->damaged ? 'damaged' : ($site->production_ready ? 'ready' : 'not_ready') }}">{{ $site->name }}{{ $site->damaged ? ' (Damaged)' : ($site->production_ready ? '' : ' (Not Ready)') }}</option>
                                @endforeach
                            </select></label>
                            <label>Available Ready unit <select data-unit required><option value="">Select a site first</option></select></label>
                        </div>
                        <p role="status" data-unit-state></p>
                        <strong>Unit Dimensions</strong>
                        <p data-unit-measurements>Choose a Ready unit.</p>
                    </fieldset>
                    <fieldset class="production-form-section">
                        <legend>{{ $seaweed ? 'Planting Materials' : 'Stocking Material' }}</legend>
                        @if ($mode === 'register')
                            <label>Funding source <select name="funding_source" required>
                                <option value="">Select funding</option>
                                @foreach ($fundingLabels as $value => $funding)<option value="{{ $value }}">{{ $funding }}</option>@endforeach
                            </select></label>
                        @endif
                        <label>{{ $mode === 'register' ? 'Linked input (optional)' : 'Eligible received material' }}
                            <select name="input_id" @required($mode === 'stock')></select>
                        </label>
                        <p role="status" data-input-state></p>
                    </fieldset>
                    <fieldset class="production-form-section">
                        <legend>{{ $seaweed ? 'Planting Information' : 'Stocking Information' }}</legend>
                        <div class="inventory-form-grid">
                            <label>{{ $seaweed ? 'Actual Planting Date' : 'Actual stocking date' }} <input name="stocked_on" type="date" min="0001-01-01" max="{{ $today }}" required></label>
                            <label>{{ $seaweed ? 'Planting Points' : 'Stocked quantity (fingerlings)' }} <input name="stocked_count" inputmode="numeric" pattern="[1-9][0-9]*" required></label>
                        </div>
                        <label data-kg hidden>Weight allocated (kg) <input name="kg" type="number" min="0.001" max="9999999999999.999" step="0.001" disabled></label>
                        <div role="status" data-preview-state></div>
                        <button type="button" class="workspace-button workspace-button-secondary" data-preview-retry hidden>Retry preview</button>
                        <p>{{ $seaweed ? 'Planting Density' : 'Stocking Density' }} · <span data-density>Unavailable</span></p>
                        <div data-investment hidden>
                            <label>Restocking investment <select name="investment_id" disabled></select></label>
                            <small data-investment-state></small>
                        </div>
                        <label>{{ $mode === 'register' ? 'Registration notes' : ($seaweed ? 'Planting notes' : 'Stocking notes') }} <textarea name="notes" rows="3" maxlength="2000" required></textarea></label>
                        @if ($mode === 'stock' && $startOptions['fallback'])
                            <label>Why is the Treasurer unavailable? <textarea name="fallback_reason" rows="2" maxlength="2000" required></textarea></label>
                            @if ($startOptions['foReason'])
                                <label>Why is the assigned Field Officer unavailable? <textarea name="fo_unavailable_reason" rows="2" maxlength="2000" required></textarea></label>
                            @endif
                        @endif
                    </fieldset>
                    <fieldset class="production-form-section">
                        <legend>Confirmation Summary</legend>
                        <p data-production-review></p>
                        <p class="inventory-notice inventory-warning">The {{ $seaweed ? 'planting' : 'stocking' }} date is permanent. Verify the unit, date and quantity before saving.</p>
                        <label class="inventory-confirm"><input type="checkbox" required> I confirm the details above.</label>
                    </fieldset>
                @elseif ($mode === 'dimensions')
                    @include('projects.unit-dimensions', ['historical'=>true])
                @elseif ($forecastMode)
                    @if ($mode === 'adjust')
                        <div class="inventory-notice inventory-info">
                            <strong>Current forecast</strong>
                            <p>{{ $percent($survival) }} survival · {{ $kgLabel($weight) }} average weight · {{ $duration ? $duration.' days' : 'Duration unavailable' }}</p>
                            <p>{{ $forecast['Expected harvest quantity'] }} · {{ $forecast['Expected harvest date'] }}</p>
                            <small>Fill in the values you want to change. The original forecast remains in the cycle history.</small>
                        </div>
                        @if ($cycle->adjusted_at)
                            <details>
                                <summary>Original recorded forecast</summary>
                                <p>{{ $percent($cycle->survival_fraction) }} survival · {{ $kgLabel($cycle->expected_kg_each) }} average weight · {{ $cycle->culture_duration_days ? $cycle->culture_duration_days.' days' : 'Duration unavailable' }}</p>
                                <p>{{ $kgLabel($cycle->expected_kg) }} · {{ $dateLabel($cycle->expected_harvest_on) }}</p>
                            </details>
                        @endif
                    @else
                        <p class="inventory-notice inventory-info">Defaults apply to new cycles. You can leave any value blank.</p>
                    @endif
                    <label>Expected survival (%) <input name="survival_fraction" type="number" min="0.0001" max="100" step="0.0001"></label>
                    <label>Expected average weight (kg per {{ $countUnit === 'fingerlings' ? 'fish' : 'planting point' }}) <input name="expected_kg_each" type="number" min="0.000001" max="99999999.999999" step="0.000001"></label>
                    <label>Culture duration (days) <input name="culture_duration_days" type="number" min="1" max="2147483647" step="1"></label>
                    @if ($mode === 'adjust')
                        <label>Reason for adjustment <textarea name="reason" rows="3" maxlength="2000" required></textarea></label>
                        <label class="inventory-confirm"><input type="checkbox" required> I confirm these forecast changes.</label>
                    @endif
                @else
                    <p class="inventory-notice {{ $mode === 'void' ? 'inventory-error' : 'inventory-warning' }}">
                        {{ $mode === 'void' ? 'Voiding may return eligible stock to inventory. Dependent records can block voiding. The original record remains in the audit history.' : 'The stocking date is locked. The server checks inventory and dependent records before applying changes.' }}
                    </p>
                    <p>Recorded quantity <strong>{{ $facts['Stocked quantity'] }}</strong>
                        @if ($records['allocatedKg'] !== null) · {{ $kgLabel($records['allocatedKg']) }} allocated @endif
                    </p>
                    @if ($mode === 'correct')
                        <label>Corrected quantity ({{ $countUnit }}) <input name="stocked_count" inputmode="numeric" pattern="[1-9][0-9]*" value="{{ $cycle->stocked_count }}" required></label>
                        @if ($records['allocatedKg'] !== null)
                            <label>Corrected weight (kg) <input name="kg" type="number" min="0.001" max="9999999999999.999" step="0.001" value="{{ $records['allocatedKg'] }}" required></label>
                        @endif
                    @endif
                    <label>{{ $mode === 'void' ? 'Reason for voiding' : 'Reason for correction' }} <textarea name="reason" rows="3" maxlength="2000" required></textarea></label>
                    @if ($mode === 'void')
                        <label class="inventory-confirm"><input type="checkbox" required> I confirm that this stocking record should be voided.</label>
                    @endif
                @endif
            </fieldset>
        </div>
        <footer class="inventory-dialog-footer">
            <button type="button" class="workspace-button workspace-button-secondary" data-production-close>Cancel</button>
            <button type="submit" class="workspace-button {{ $mode === 'void' ? 'production-danger' : '' }}" data-production-submit>{{ $submitLabel }}</button>
        </footer>
    </form>
</dialog>
