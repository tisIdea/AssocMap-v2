<dl class="admin-record-facts">
    <div><dt>Planned start</dt><dd>{{ $project->start_date?->format('M j, Y') ?? '—' }}</dd></div>
    <div><dt>Actual start</dt><dd>{{ $project->actual_start_date?->format('M j, Y') ?? '—' }}</dd></div>
    @if ($project->hasDelayedStart())
        <div><dt>Start status</dt><dd>Delayed Start</dd></div>
    @endif
</dl>
