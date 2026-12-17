@extends('layouts.admin')

@section('title', 'Projects')

@section('content')
    <x-admin.page-header title="Projects and monitoring" :description="$associationFilter?->name"
        :back="$associationFilter ? route('admin.associations.show', $associationFilter) : null" back-label="Back to association">
        @if ($projects->total())
            <a href="{{ route('admin.workspace.trainings') }}">Trainings</a>
            <a href="{{ route('admin.workspace.program-activities') }}">Program Activities</a>
        @endif
        <a href="{{ route('admin.commodities.harvest-windows') }}">Commodity harvest windows</a>
        <a class="workspace-button" href="{{ route('admin.projects.create', $associationFilter ? ['association' => $associationFilter->id] : []) }}"><x-workspace-icon name="plus" /> Register project</a>
    </x-admin.page-header>

    @if ($projects->total() || $search !== '' || $openIssues || $activeOnly || $associationFilter)
    <section class="workspace-card admin-record-panel" aria-labelledby="projects-heading">
        <x-admin.record-filters :action="route('admin.projects.index')" :search="$search" :filtered="$openIssues || $activeOnly || $associationFilter !== null" label="Search by project code or name">
            @if ($associationFilter)
                <input type="hidden" name="association_id" value="{{ $associationFilter->id }}">
            @endif
            <div class="admin-field">
                <label for="attention">Show projects</label>
                <select id="attention" name="attention">
                    <option value="">All projects</option>
                    <option value="active" @selected($activeOnly)>Active projects</option>
                    <option value="open-issues" @selected($openIssues)>With open issues</option>
                </select>
            </div>
        </x-admin.record-filters>

        <div class="admin-record-panel-heading">
            <h2 id="projects-heading">Project register</h2>
            <p>{{ $projects->total() }} {{ Str::plural('project', $projects->total()) }}</p>
        </div>
        @if ($projects->isEmpty())
            <p class="admin-record-empty">{{ $search !== '' || $openIssues || $activeOnly || $associationFilter ? 'No projects match these filters.' : 'No projects have been recorded yet.' }}</p>
        @else
            <ul class="admin-record-list" role="list">
                @foreach ($projects as $project)
                    <li class="admin-record-row">
                        <div>
                            <a class="admin-record-name" href="{{ route('admin.projects.show', $project) }}">{{ $project->project_name }}</a>
                            <p class="admin-record-note">{{ $project->project_code }}</p>
                        </div>
                        <dl class="admin-record-facts">
                            <div><dt>Association</dt><dd>{{ $project->association->name }}</dd></div>
                            <div><dt>Association location</dt><dd>{{ $project->association->barangay->name }}, {{ $project->association->barangay->municipality->name }}</dd></div>
                            <div><dt>Status</dt><dd><span class="admin-record-badge">{{ $project->displayStatus() }}</span> @if ($project->archived_at) <span class="admin-record-badge">Archived</span> @endif</dd></div>
                        </dl>
                    </li>
                @endforeach
            </ul>
        @endif
        <x-admin.record-pagination :records="$projects" label="Project register pages" />
    </section>
    @endif
@endsection
