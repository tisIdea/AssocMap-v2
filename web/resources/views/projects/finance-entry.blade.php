@php
    use App\Models\FinanceEntryType;
    use App\Models\ProjectFundingSource;

    $linkedCycle = $recordCycle($entry);
    [$status, $statusLabel] = $statusBadge($entry);
    $detailFacts = match($type) {
        FinanceEntryType::Sales => [
            'Quantity sold' => $kg($entry->quantity_sold), 'Unit price per kg' => $money($entry->unit_price),
            ...($linkedCycle?->funding_source === ProjectFundingSource::Association ? ['Gross amount' => $money($entry->gross_revenue)] : []),
            'Buyer' => $entry->buyer ?? null,
        ],
        FinanceEntryType::Uses => ['Quantity used' => $kg($entry->quantity_used), 'Use type' => Str::headline($entry->purpose->value)],
        FinanceEntryType::Expenses => ['Category' => Str::headline($entry->category), 'Amount' => $money($entry->amount), 'Purchase reference' => $entry->input_id],
        FinanceEntryType::Investments => ['Funding source' => $entry->source, 'Planned amount' => $entry->amount === null ? null : $money($entry->amount), 'Linked expense' => $entry->expense_id],
    };
@endphp
<template data-finance-template="detail" data-title="{{ $pending ? 'Review entry' : 'Transaction details' }}" data-context="{{ $scope($linkedCycle) }}">
    <div class="inventory-dialog-body">
        <div><span class="inventory-badge" data-status="{{ $status }}">{{ $statusLabel }}</span></div>
        <h3>{{ $recordTitle($entry) }}</h3>
        <dl class="admin-record-facts">
            @foreach (['Transaction date' => $date($entry->$dateField), 'Recorded by' => $person($entry->recordedBy), 'Covered role' => $entry->covered_role?->value] + $detailFacts as $label => $value)
                @if ($value !== null)
                    <div><dt>{{ $label }}</dt><dd class="break-words">{{ $value }}</dd></div>
                @endif
            @endforeach
            @if ($entry->harvest)
                <div><dt>Harvest</dt><dd>{{ Str::headline($entry->harvest->kind->value) }} · {{ $date($entry->harvest->harvest_date) }} · {{ $kg($entry->harvest->quantity) }}</dd></div>
            @endif
        </dl>
        @if ($type === FinanceEntryType::Sales && $entry->evidence_key)
            <section class="inventory-panel production-facts">
                <h3>Private evidence</h3>
                <a class="workspace-button workspace-button-secondary" href="{{ route('projects.finance.sales.evidence', [$project, $entry->id]) }}">Download evidence</a>
            </section>
        @endif
        @if ($type !== FinanceEntryType::Investments)
            <section class="inventory-notice inventory-info">
                <h3>Review information</h3>
                @if ($entry->reviewed_at)
                    <p>{{ $person($entry->reviewedBy) }} · {{ $date($entry->reviewed_at) }}</p>
                    @if ($entry->review_reason)<p class="break-words">{{ $entry->review_reason }}</p>@endif
                @elseif ($entry->acceptance_method)
                    <p>{{ $entry->acceptance_method->label() }}</p>
                    @if ($entry->fallback_reason)<p class="break-words">{{ $entry->fallback_reason }}</p>@endif
                @elseif ($entry->status === \App\Models\FinanceVerificationStatus::PendingVerification)
                    <p>Awaiting an eligible independent reviewer.</p>
                @endif
            </section>
        @endif
        @if ($change)
            <section class="inventory-panel production-facts">
                <h3>Pending {{ $change->kind }} request</h3>
                <p>The current amount and stock allocation stay effective until approval.</p>
                <p class="break-words">{{ $change->reason }}</p>
                @if ($change->fallback_reason)<p class="break-words">{{ $change->fallback_reason }}</p>@endif
                @if ($change->proposed_values)
                    <dl class="admin-record-facts">
                        @foreach (Arr::except($change->proposed_values, ['evidence_key']) as $field => $value)
                            <div><dt>Proposed {{ Str::headline($field) }}</dt><dd class="break-words">{{ $value ?? 'Removed' }}</dd></div>
                        @endforeach
                    </dl>
                    @if (isset($change->proposed_values['evidence_key']))
                        <a class="workspace-button workspace-button-secondary" href="{{ route('projects.finance.sales.change-evidence', [$project, $entry->id, $change->id]) }}">Download proposed evidence</a>
                    @endif
                @endif
            </section>
        @endif
    </div>
    <footer class="inventory-dialog-footer">
        <a class="workspace-button workspace-button-secondary" href="{{ $listUrl }}">Back to records</a>
        @if (in_array('resubmit', $finance['actions'], true))
            <button class="workspace-button workspace-button-secondary" type="button" data-finance-open="resubmit">Edit and resubmit</button>
        @endif
        @if (in_array('correct', $finance['actions'], true))
            <button class="workspace-button workspace-button-secondary" type="button" data-finance-open="correct">Correct and accept</button>
        @endif
        @foreach (['withdraw' => 'Withdraw entry', 'propose-correction' => 'Request correction', 'propose-withdrawal' => 'Request withdrawal',
            'approve-change' => 'Approve request', 'decline-change' => 'Decline request'] as $mode => $label)
            @if (in_array($mode, $finance['actions'], true))
                <button class="workspace-button workspace-button-secondary" type="button" data-finance-open="{{ $mode }}">{{ $label }}</button>
            @endif
        @endforeach
        @if (in_array('review', $finance['actions'], true))
            <button class="workspace-button workspace-button-secondary" type="button" data-finance-open="return">Return entry</button>
            <button class="workspace-button" type="button" data-finance-open="verify">Verify entry</button>
        @endif
    </footer>
</template>
@foreach ($finance['actions'] as $action)
    @foreach ($action === 'review' ? ['verify', 'return'] : [$action] as $mode)
        @include('projects.finance-form', ['record' => $entry])
    @endforeach
@endforeach
