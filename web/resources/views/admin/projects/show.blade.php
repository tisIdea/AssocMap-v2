@extends('layouts.admin')

@section('title', $project->project_name)

@section('content')
    <p class="admin-record-back"><a href="{{ route('admin.projects.index') }}">Back to Projects</a></p>
    @if (session('status'))
        <p class="workspace-notice" role="status">{{ session('status') }}</p>
    @endif
    <header class="dashboard-heading">
        <div>
            <h1>{{ $project->project_name }}</h1>
            <p>{{ $project->project_code }}</p>
        </div>
        <div class="admin-record-actions">
            <span class="admin-record-badge">{{ $project->implementation_status }}</span>
            @if ($project->archived_at)
                <span class="admin-record-badge">Archived</span>
            @endif
        </div>
    </header>

    <div class="admin-record-sections">
        <section class="workspace-card admin-record-panel" aria-labelledby="project-details-heading">
            <div class="admin-record-panel-heading"><h2 id="project-details-heading">Project details</h2></div>
            <dl class="admin-record-facts">
                <div><dt>Association</dt><dd>
                    @if ($project->association->archived_at === null)
                        <a href="{{ route('admin.associations.show', $project->association) }}">{{ $project->association->name }}</a>
                    @else
                        {{ $project->association->name }} (archived)
                    @endif
                </dd></div>
                <div><dt>Association location</dt><dd>{{ $project->association->barangay->name }}, {{ $project->association->barangay->municipality->name }}</dd></div>
                <div><dt>Project type</dt><dd>{{ $project->project_type }}</dd></div>
                <div><dt>Implementation type</dt><dd>{{ $project->implementation_type }}</dd></div>
                <div><dt>Commodity</dt><dd>{{ $project->commodity?->name ?? '—' }}</dd></div>
                <div><dt>Production system</dt><dd>{{ $project->production_system ?? '—' }}</dd></div>
            </dl>
            @if ($project->project_description)
                <p class="admin-project-description">{{ $project->project_description }}</p>
            @endif
        </section>

        <section class="workspace-card admin-record-panel" aria-labelledby="project-approval-heading">
            <div class="admin-record-panel-heading"><h2 id="project-approval-heading">Approval document</h2></div>
            @if ($project->approvalDocument)
                <dl class="admin-record-facts">
                    <div><dt>PDF</dt><dd><a href="{{ route('admin.projects.approval.download', $project) }}">{{ $project->approvalDocument->original_filename }}</a></dd></div>
                    @if ($project->approvalDocument->reference_number !== null)
                        <div><dt>Official reference number</dt><dd>{{ $project->approvalDocument->reference_number }}</dd></div>
                    @endif
                    @if ($project->approvalDocument->issue_date)
                        <div><dt>Issue date</dt><dd>{{ $project->approvalDocument->issue_date->format('M j, Y') }}</dd></div>
                    @endif
                </dl>
            @else
                <p>No approval PDF is attached to this project.</p>
            @endif
        </section>

        <section class="workspace-card admin-record-panel" aria-labelledby="project-schedule-heading">
            <div class="admin-record-panel-heading"><h2 id="project-schedule-heading">Schedule</h2></div>
            <dl class="admin-record-facts">
                <div><dt>Start date</dt><dd>{{ $project->start_date?->format('M j, Y') ?? '—' }}</dd></div>
                <div><dt>Expected end date</dt><dd>{{ $project->expected_end_date?->format('M j, Y') ?? '—' }}</dd></div>
                @if ($project->actual_end_date)
                    <div><dt>Actual end date</dt><dd>{{ $project->actual_end_date->format('M j, Y') }}</dd></div>
                @endif
            </dl>
        </section>

        <section class="workspace-card admin-record-panel" aria-labelledby="project-targets-heading">
            <div class="admin-record-panel-heading"><h2 id="project-targets-heading">Targets and recorded results</h2></div>
            <dl class="admin-record-facts">
                <div><dt>Target quantity</dt><dd>{{ $project->target_units ?? '—' }} @if ($project->target_units !== null) {{ $project->unit_label }} @endif</dd></div>
                <div><dt>Expected production</dt><dd>{{ $project->expected_production === null ? '—' : trim($project->expected_production.' '.$project->production_unit) }}</dd></div>
                <div><dt>Expected income (PHP)</dt><dd>{{ $project->expected_income ?? '—' }}</dd></div>
                <div>
                    <dt>Harvested by unit</dt>
                    <dd>
                        @forelse ($harvestTotals as $total)
                            <div>{{ $total->quantity }} {{ $total->unit }}</div>
                        @empty
                            No harvests recorded
                        @endforelse
                    </dd>
                </div>
                <div><dt>Gross sales recorded (PHP)</dt><dd>{{ $grossRevenue }}</dd></div>
            </dl>
        </section>
    </div>
@endsection
