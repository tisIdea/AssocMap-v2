@extends('layouts.admin')

@section('title', $project->project_name)
@section('workspace-current-route', match (request()->query('records')) {
    'trainings' => 'admin.workspace.trainings',
    'deliveries' => 'admin.workspace.program-activities',
    default => 'admin.projects.show',
})

@section('content')
    <p class="admin-record-back"><a href="{{ route('admin.projects.index') }}">Back to Projects</a></p>
    <x-admin.feedback heading="The change could not be saved." />
    <header class="dashboard-heading">
        <div>
            <h1>{{ $project->project_name }}</h1>
            <p>{{ $project->project_code }}</p>
        </div>
        <div class="admin-record-actions">
            <x-admin.status>{{ $project->implementation_status }}</x-admin.status>
            @if ($project->archived_at)
                <x-admin.status>Archived</x-admin.status>
            @endif
            @if ($sitesAvailable)
                <a class="workspace-button" href="{{ route('admin.projects.sites', $project) }}">Map Locations</a>
                <a class="workspace-button" href="{{ route('projects.site-readiness', $project) }}">Site readiness</a>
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
            @include('projects.start-status')
            <dl class="admin-record-facts">
                <div><dt>Estimated delivery duration</dt><dd>{{ $project->estimated_delivery_duration ?? '—' }}</dd></div>
                <div><dt>Expected end date</dt><dd>{{ $project->expected_end_date?->format('M j, Y') ?? '—' }}</dd></div>
                @if ($project->actual_end_date)
                    <div><dt>Actual end date</dt><dd>{{ $project->actual_end_date->format('M j, Y') }}</dd></div>
                @endif
            </dl>
        </section>

        @if ($project->archived_at === null)
            <nav class="flex flex-wrap gap-4" aria-label="Project monitoring">
                <a href="{{ route('projects.production', $project) }}">Production cycles</a>
                <a href="{{ route('projects.issues.index', $project) }}">Issues and member reports</a>
            </nav>
        @endif
        @include('admin.projects.monitoring-summary')
        @include('admin.projects.monitoring-records')
    </div>
@endsection
