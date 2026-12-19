<section class="workspace-card admin-record-panel" aria-labelledby="project-targets-heading">
    <div class="admin-record-panel-heading"><h2 id="project-targets-heading">Project activity summary</h2></div>
    <dl class="admin-record-facts">
        @foreach (['delivery' => 'Delivery', 'production' => 'Production', 'income' => 'Gross sales (PHP)'] as $key => $title)
            @php
                $comparison = $summary[$key];
                $unit = $comparison['unit'] ?? '';
            @endphp
            <div>
                <dt>{{ $title }}</dt>
                <dd>
                    @if ($key === 'delivery')
                        <div>Target {{ $comparison['expected'] === null ? '—' : trim($comparison['expected'].' '.$unit) }}</div>
                    @endif
                    <div>Recorded {{ $comparison['actual'] === null ? '—' : trim($comparison['actual'].' '.$unit) }}</div>
                </dd>
            </div>
        @endforeach
        <div>
            <dt>Harvested by unit</dt>
            <dd>
                @forelse ($summary['harvested_by_unit'] as $unit => $quantity)
                    <div>{{ $quantity }} {{ $unit }}</div>
                @empty
                    No harvests recorded
                @endforelse
            </dd>
        </div>
        <div><dt>Income indicator</dt><dd>{{ $summary['income_generating'] ? 'Income recorded' : 'No income recorded' }}</dd></div>
    </dl>
</section>

@if (isset($summary['closure']))
<section class="workspace-card admin-record-panel" aria-labelledby="closure-heading" id="closure-review">
    <div class="admin-record-panel-heading">
        <h2 id="closure-heading">Closure review</h2>
        @if ($project->closed_at)
            <x-admin.status active>Closed</x-admin.status>
        @elseif ($summary['closure_eligible'])
            <x-admin.status active>Ready for decision</x-admin.status>
        @else
            <x-admin.status>{{ $project->implementation_status === 'Cancelled' ? 'Cancelled' : 'Closure unavailable' }}</x-admin.status>
        @endif
    </div>
    @if ($project->closed_at)
        <p>Closed on <time datetime="{{ $project->closed_at->toIso8601String() }}">{{ $project->closed_at->timezone('Asia/Manila')->format('M j, Y') }}</time>
            by {{ $project->closingAdministrator?->first_name }} {{ $project->closingAdministrator?->last_name }}.</p>
    @else
        <dl class="admin-record-facts">
            <div><dt>Latest eligible visit</dt><dd>{{ $summary['closure']['closure_visit']?->visit_date->format('M j, Y') ?? 'A project visit is required on or after the project start date.' }}</dd></div>
        </dl>
        @if ($summary['closure']['blockers'])
            <ul>
                @foreach ($summary['closure']['blockers'] as $blocker)<li>{{ $blocker }}</li>@endforeach
            </ul>
        @endif
        @if ($summary['closure_eligible'])
            <details class="admin-confirmation">
                <summary>Review closure decision</summary>
                <p>Closing this project sets its status to Completed, records the closure date, and ends new project activity entries.</p>
                <form method="POST" action="{{ route('admin.projects.close', $project) }}">
                    @csrf
                    <button class="workspace-button" type="submit">Confirm project closure</button>
                </form>
            </details>
        @endif
    @endif
</section>
@endif
