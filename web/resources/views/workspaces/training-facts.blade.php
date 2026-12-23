<dl class="training-facts">
    <div><dt>Association</dt><dd>{{ $detail->association_name }}</dd></div>
    <div><dt>Project</dt><dd>{{ $detail->project_name }}</dd></div>
    <div><dt>{{ $detail->status === 'completed' ? 'Actual date' : 'Scheduled date' }}</dt>
        <dd>{{ \Carbon\CarbonImmutable::parse($detail->activity_date)->format('M j, Y') }}</dd></div>
    @if ($detail->display_time)<div><dt>Time</dt><dd>{{ $detail->display_time }} PHT</dd></div>@endif
    <div><dt>Venue</dt><dd>{{ $detail->location ?? 'Not recorded' }}</dd></div>
</dl>
