<dl class="admin-record-facts">
    <div><dt>Quantity planned</dt><dd>{{ $record->planned === null ? '—' : $record->planned.' '.$record->unit }}</dd></div>
    <div><dt>Unit of measure</dt><dd>{{ $record->unit }}</dd></div>
    <div><dt>Scheduled delivery date</dt><dd>{{ $record->scheduled_on ?? '—' }}</dd></div>
    <div><dt>Actual delivery date</dt><dd>{{ $record->last_receipt_on ?? $record->delivered_on ?? '—' }}</dd></div>
    <div><dt>Total received</dt><dd>{{ $record->received }} {{ $record->unit }}</dd></div>
    <div><dt>Remaining quantity</dt><dd>{{ $record->remaining === null ? '—' : $record->remaining.' '.$record->unit }}</dd></div>
    <div><dt>Receipt progress</dt><dd>{{ $record->progress }}</dd></div>
    @if ($record->site_name)
        <div><dt>Receiving site</dt><dd>{{ $record->site_name }}</dd></div>
    @endif
    @if ($record->deferred_reason)
        <div><dt>Deferral reason</dt><dd>{{ $record->deferred_reason }}</dd></div>
    @endif
</dl>
