@extends('layouts.field-officer')
@section('title', $project->project_name)
@section('content')
    <p><a href="{{ route('field-officer.workspace.projects') }}">Back to projects</a></p>
    <h1>{{ $project->project_name }}</h1>
    <p>{{ $project->association->name }} &middot; {{ $project->displayStatus() }}</p>
    @if ($project->project_acronym)<p>{{ $project->project_acronym }}</p>@endif
    @include('projects.start-status')
    @if ($project->approval_document_id)
        <p><a href="{{ route('field-officer.projects.approval.download', $project) }}">Download approval PDF</a></p>
    @endif
    <nav class="flex flex-wrap gap-4" aria-label="Project workspace">
        <a href="{{ route('projects.inputs', $project) }}">Project Inputs</a>
        <a href="{{ route('projects.site-readiness', $project) }}">Site Progress</a>
        <a href="{{ route('field-officer.projects.schedule', ['project' => $project, 'type' => 'trainings']) }}">Training</a>
        <a href="{{ route('projects.production', $project) }}">Production monitoring</a>
        <a href="{{ route('projects.issues.index', $project) }}">Official issues</a>
    </nav>
    @if ($project->canMapSites())
        <p><a class="workspace-button" href="{{ route('gis.index', ['project' => $project->id]) }}">Map Locations</a></p>
    @endif
    @if (session('status')) <p class="workspace-notice" role="status">{{ session('status') }}</p> @endif
    @foreach ($errors->all() as $error) <p class="error" role="alert">{{ $error }}</p> @endforeach
    <form class="workspace-card workspace-form-card admin-project-form" method="POST" action="{{ route('field-officer.projects.visits.store', $project) }}">
        @csrf
        <h2>Record a visit</h2>
        <x-admin.project-field name="visit_date" label="Visit date" type="date" required />
        <x-admin.project-field name="visit_type" label="Visit type" type="select" required>
            @foreach (['Initial', 'Regular', 'Follow-up', 'Supplemental', 'Final'] as $type)
                <option @selected(old('visit_type') === $type)>{{ $type }}</option>
            @endforeach
        </x-admin.project-field>
        <x-admin.project-field name="observations" label="Observations" type="textarea" required />
        <x-admin.project-field name="recommendations" label="Recommendations" type="textarea" required />
        <x-admin.project-field name="follow_up_date" label="Follow-up date" type="date" />
        <button class="workspace-button" type="submit">Save visit</button>
    </form>
    @if ($visits->isNotEmpty() || $visits->hasPages())
    <section class="workspace-card admin-record-panel">
        <h2>Your visit reports</h2>
        @foreach ($visits as $visit)
            <article><h3>{{ $visit->visit_date->toDateString() }} &middot; {{ $visit->visit_type }}</h3><p>{{ $visit->observations }}</p><p>{{ $visit->recommendations }}</p></article>
        @endforeach
        <x-admin.record-pagination :records="$visits" label="Visit pages" />
    </section>
    @endif
@endsection
