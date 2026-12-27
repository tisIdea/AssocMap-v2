@php
    $edit = in_array($mode, ['correct', 'resubmit', 'propose-correction'], true);
    $sale = $mode === 'sale' || ($edit && $type === \App\Models\FinanceEntryType::Sales);
    $use = $mode === 'use' || ($edit && $type === \App\Models\FinanceEntryType::Uses);
    $expense = $mode === 'expense' || ($edit && $type === \App\Models\FinanceEntryType::Expenses);
    $allocation = in_array($mode, ['sale', 'use'], true);
    $created = $allocation || in_array($mode, ['expense', 'investment'], true);
    $path = match ($mode) {
        'sale' => route('projects.finance.sales.store', [$project, 'CYCLE_ID', 'HARVEST_ID'], false),
        'use' => route('projects.finance.uses.store', [$project, 'CYCLE_ID', 'HARVEST_ID'], false),
        'expense' => route('projects.finance.expenses.store', $project, false),
        'investment' => route('projects.finance.investments.store', $project, false),
        'verify', 'return' => route('projects.finance.review', [$project, $type, $record->id], false),
        'propose-correction', 'propose-withdrawal' => route('projects.finance.propose', [$project, $type, $record->id], false),
        'approve-change', 'decline-change' => route('projects.finance.decide-change', [$project, $type, $record->id, $change->id], false),
        default => route('projects.finance.'.$mode, [$project, $type, $record->id], false),
    };
    $title = match ($mode) {
        'sale' => 'Record Harvest Sale', 'use' => 'Record Non-Sale Use', 'expense' => 'Record Expense',
        'investment' => 'Plan Investment', 'verify' => 'Verify Entry', 'return' => 'Return Entry',
        'correct' => 'Correct and Accept', 'resubmit' => 'Resubmit for Review',
        'withdraw' => 'Withdraw Entry', 'propose-correction' => 'Request Correction', 'propose-withdrawal' => 'Request Withdrawal',
        'approve-change' => 'Approve Request', 'decline-change' => 'Decline Request',
    };
    $dateName = match (true) {
        $sale => 'sale_date', $use => 'used_on', $expense => 'incurred_on', $mode === 'investment' => 'planned_on', default => null,
    };
    $preparation = $choices['preparation'] ?? [];
@endphp
<template data-finance-template="{{ $mode }}" data-title="{{ $title }}">
    <form class="finance-form" action="{{ $path }}" method="post" data-finance-form
          data-expected="{{ $created ? 201 : 204 }}" @if ($sale) enctype="multipart/form-data" @endif>
        @csrf
        <div class="inventory-dialog-body">
            <div class="inventory-notice inventory-error" tabindex="-1" role="alert" data-finance-errors hidden></div>
            <fieldset data-finance-fields>
                @if ($record && ! in_array($mode, ['approve-change', 'decline-change'], true))
                    <input type="hidden" name="entry_version" value="{{ $record->entry_version ?? $record->id }}">
                @endif
                @if (in_array($mode, ['propose-correction', 'propose-withdrawal'], true))
                    <input type="hidden" name="kind" value="{{ $mode === 'propose-correction' ? 'correction' : 'withdrawal' }}">
                @endif
                @if (in_array($mode, ['approve-change', 'decline-change'], true))
                    <input type="hidden" name="decision" value="{{ $mode === 'approve-change' ? 'approve' : 'decline' }}">
                @endif
                @if ($allocation)
                    <div class="production-actions" role="group" aria-label="Harvest allocation type">
                        <button class="workspace-button {{ $sale ? '' : 'workspace-button-secondary' }}" type="button" data-finance-open="sale" aria-pressed="{{ $sale ? 'true' : 'false' }}">Record sale</button>
                        <button class="workspace-button {{ $use ? '' : 'workspace-button-secondary' }}" type="button" data-finance-open="use" aria-pressed="{{ $use ? 'true' : 'false' }}">Record use</button>
                    </div>
                    <dl class="admin-record-facts">
                        <div><dt>Harvest date</dt><dd data-finance-harvest-date></dd></div>
                        <div><dt>Available stock</dt><dd data-finance-available></dd></div>
                    </dl>
                @endif
                @if ($dateName)
                    <label>{{ match ($dateName) { 'sale_date' => 'Sale date', 'used_on' => 'Use date', 'incurred_on' => 'Actual expense date', default => 'Date plan recorded' } }}
                        <input type="date" name="{{ $dateName }}" value="{{ $record?->$dateName?->toDateString() ?? $today }}" max="{{ $today }}"
                            @if ($record?->harvest) min="{{ $record->harvest->harvest_date->toDateString() }}" @endif required>
                    </label>
                @endif
                @if ($sale || $use)
                    @php($quantity = $sale ? 'quantity_sold' : 'quantity_used')
                    <label>Quantity (kg)<input type="number" name="{{ $quantity }}" value="{{ $record?->$quantity }}" min="0.001" step="0.001" max="9999999999999.999" required></label>
                @endif
                @if ($sale)
                    <label>Unit price (₱/kg)<input type="number" name="unit_price" value="{{ $record?->unit_price }}" min="0.01" step="0.01" max="99999999999999.99" required></label>
                    <label>Buyer (optional)<input name="buyer" value="{{ $record?->buyer }}" maxlength="150"></label>
                    @if ($sale)
                        <label>Private evidence (optional)<input name="evidence" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf"
                            aria-describedby="finance-evidence-help" data-max-bytes="{{ config('project-workflow.evidence_max_kb') * 1024 }}">
                        </label>
                        <p id="finance-evidence-help" class="admin-record-note">JPG, PNG, WebP or PDF up to {{ config('project-workflow.evidence_max_kb') / 1024 }} MiB. Authorized download only.</p>
                    @endif
                @endif
                @if ($use)
                    <label>Use type
                        <select name="purpose" required>
                            <option value="">Select a use</option>
                            @foreach (\App\Models\HarvestUsePurpose::cases() as $purpose)
                                <option value="{{ $purpose->value }}" @selected($purpose === $record?->purpose)>{{ Str::headline($purpose->value) }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @if ($allocation)
                    <p class="inventory-notice inventory-info">{{ $sale ? 'Pending and returned sales reserve stock. Income counts after acceptance.' : 'Non-sale use reduces available stock immediately.' }}</p>
                @endif
                @if ($expense)
                    <label>Category
                        @if ($mode === 'expense' && $preparation)
                            <select name="category" required>
                                @foreach ($preparation as $category => $inputCategory)
                                    <option value="{{ $category }}" data-input-category="{{ $inputCategory }}">{{ Str::headline($category) }}</option>
                                @endforeach
                            </select>
                        @else
                            <input name="category" value="{{ $record?->category }}" maxlength="100" required>
                        @endif
                    </label>
                    <label>Amount (₱)<input type="number" name="amount" value="{{ $record?->amount }}" min="0.01" step="0.01" max="99999999999999.99" required></label>
                    @if ($mode === 'expense')
                        @unless ($preparation)
                            <label>Production cycle
                                <select name="cycle_id">
                                    <option value="">Select a cycle if applicable</option>
                                    @foreach ($choices['cycles'] as $choice)
                                        <option value="{{ $choice->id }}">{{ $scope($choice) }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endunless
                        <label>Association purchase
                            <select name="input_id" @required($preparation !== [])>
                                <option value="">Select an eligible purchase</option>
                                @foreach ($choices['purchases'] as $purchase)
                                    <option value="{{ $purchase->id }}" data-input-category="{{ $purchase->category->value }}">{{ $purchase->item }}</option>
                                @endforeach
                            </select>
                        </label>
                        <p class="admin-record-note">{{ $preparation ? 'Link an eligible purchase for this preparation category.' : 'Link a production cycle, an eligible association purchase, or both. Each purchase can be linked once.' }}</p>
                    @endif
                @endif
                @if ($mode === 'investment')
                    <p class="inventory-notice inventory-info">Investment plans are available for association-funded stocking. They do not reduce income.</p>
                    <label>Investment funding
                        <select data-investment-mode>
                            <option value="manual">Enter source and amount</option>
                            <option value="linked" @disabled($choices['expenses']->isEmpty())>Link an existing expense</option>
                        </select>
                    </label>
                    <fieldset data-investment-fields="manual">
                        <label>Funding source<input name="source" maxlength="150" required></label>
                        <label>Planned amount (₱)<input type="number" name="amount" min="0.01" step="0.01" max="99999999999999.99" required></label>
                    </fieldset>
                    <fieldset data-investment-fields="linked" hidden disabled>
                        <label>Eligible expense
                            <select name="expense_id" required>
                                <option value="">Select an eligible expense</option>
                                @foreach ($choices['expenses'] as $choice)
                                    <option value="{{ $choice->id }}" data-incurred-on="{{ $choice->incurred_on->toDateString() }}">{{ Str::headline($choice->category) }} · {{ $date($choice->incurred_on) }} · {{ $money($choice->amount) }}</option>
                                @endforeach
                            </select>
                        </label>
                    </fieldset>
                @endif
                @if (in_array($mode, ['verify', 'return'], true))
                    <input type="hidden" name="decision" value="{{ $mode }}">
                    <p>{{ $mode === 'verify' ? 'Confirm that you have independently checked the entry and any supporting evidence.' : 'The Treasurer can correct or withdraw the returned entry. Returned sales keep their stock reservation.' }}</p>
                @elseif ($mode === 'resubmit')
                    <p>The current stock balance will be checked again. Sales and expenses return to independent review.</p>
                @elseif ($mode === 'correct')
                    <p>Change a value or attach replacement evidence. Your correction takes effect immediately with a recorded reason.</p>
                @elseif ($mode === 'withdraw')
                    <p>Withdrawal releases any reservation and keeps the record in history.</p>
                @elseif (in_array($mode, ['propose-correction', 'propose-withdrawal'], true))
                    <p>The current official values stay in effect until the assigned Field Officer approves this request.</p>
                @endif
                @if (! $created && $mode !== 'verify')
                    <label>Reason<textarea name="reason" maxlength="2000" required></textarea></label>
                @endif
                @if (($created || in_array($mode, ['resubmit', 'withdraw', 'propose-correction', 'propose-withdrawal'], true)) && $finance['fallback'])
                    <label>Why is the Treasurer unavailable?<textarea name="fallback_reason" maxlength="2000" required></textarea></label>
                    @if ($finance['foUnavailable'])
                        <label>Why is the assigned Field Officer unavailable?<textarea name="fo_unavailable_reason" maxlength="2000" required></textarea></label>
                    @endif
                @endif
            </fieldset>
        </div>
        <footer class="inventory-dialog-footer">
            <button class="workspace-button workspace-button-secondary" type="button" data-finance-back>{{ $allocation || $record ? 'Back' : 'Cancel' }}</button>
            <button class="workspace-button" type="submit" data-finance-submit>{{ $created ? 'Confirm and save' : $title }}</button>
        </footer>
    </form>
</template>
