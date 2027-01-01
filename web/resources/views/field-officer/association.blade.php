@extends('layouts.field-officer')

@section('title', $association->name)
@section('workspace-context-label', 'Association Management')
@section('main-class', 'admin-association-page admin-association-overview')

@section('content')
    <x-admin.page-header :title="$association->name" :description="$association->barangay->name.', '.$association->barangay->municipality->name"
        class="admin-association-heading">
        <x-admin.status :active="$activeProjectCount > 0">{{ $activeProjectCount > 0 ? 'Active projects' : 'No active projects' }}</x-admin.status>
    </x-admin.page-header>
    <x-admin.feedback :validation="false" />
    @include('field-officer.association-navigation', ['selectedAssociation' => $association->id])

    <div class="admin-record-sections" id="field-association-panel" role="tabpanel" aria-labelledby="field-association-current-tab">
        <x-admin.association-overview :association="$association" :active-project-count="$activeProjectCount"
            :commodities="$commodities" registration-url="#registration-reference" :show-member-count="true"
            :project-create-url="route('field-officer.projects.create', ['association' => $association->id])">
            <x-association-description :association="$association" :action="route('field-officer.associations.description.update', $association)" />
        </x-admin.association-overview>

        @if ($association->initial_roster_pending)
            <section class="workspace-card admin-record-panel" aria-labelledby="initial-roster-heading">
                <div class="admin-record-panel-heading">
                    <h2 id="initial-roster-heading">Member roster</h2>
                    <x-admin.status>Roster pending</x-admin.status>
                </div>
                <p class="admin-record-note">Review and submit at least 15 distinct, valid members to complete the initial roster.</p>
                <a class="workspace-button" href="{{ route('field-officer.associations.roster.create', $association) }}">Import initial roster</a>
            </section>
        @else
            <x-admin.association-roster-preview :association="$association" :members="$members" :member-search="$memberSearch"
                :today="$today" :roles="$roles" :account-statuses="$accountStatuses"
                :roster-url="route('field-officer.associations.members.index', $association)"
                :overview-url="route('field-officer.associations.show', $association)" edit-route="field-officer.associations.members.edit" />
        @endif

        @include('admin.associations.registration-reference-panel', ['referenceRoutes' => 'field-officer.associations'])

        <section class="workspace-card admin-record-panel" aria-labelledby="association-records-heading">
            <h2 id="association-records-heading">Association records</h2>
            <nav class="flex flex-wrap gap-4" aria-label="Association records">
                <a href="{{ route('field-officer.workspace.association-officers', ['association' => $association->id]) }}">Association Officers</a>
                <a href="{{ route('field-officer.associations.officers.appoint', $association) }}">Manage association officers</a>
                <a href="{{ route('membership-applications.index', $association) }}">Review membership applications</a>
            </nav>
            @if ($projects->isNotEmpty())
                <ul class="admin-dashboard-links">
                    @foreach ($projects as $project)
                        <li><a href="{{ route('field-officer.projects.show', $project) }}">{{ $project->project_name }}</a></li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
@endsection
