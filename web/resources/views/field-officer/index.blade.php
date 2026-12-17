@extends('layouts.field-officer')
@section('title', $title)
@section('content')
    <h1>{{ $title }}</h1>
    @if ($pendingSites?->isNotEmpty() || $pendingSites?->hasPages())
        <section class="workspace-card admin-record-panel" aria-labelledby="site-verification-heading">
            <h2 id="site-verification-heading">Sites For Verification</h2>
            <ul class="admin-dashboard-links">
                @foreach ($pendingSites as $site)
                    <li><a href="{{ route('projects.site-readiness', $site->project_id) }}">{{ $site->name }} · {{ $site->project_name }}</a>
                        (completed {{ $site->installation_completed_on }})</li>
                @endforeach
            </ul>
            <x-admin.record-pagination :records="$pendingSites" label="Sites for verification" />
        </section>
    @endif
    @if ($associations->isNotEmpty() && request()->routeIs('field-officer.index'))
        <section class="workspace-card admin-record-panel" aria-labelledby="assigned-heading">
            <h2 id="assigned-heading">Assigned Associations</h2>
            <ul class="admin-dashboard-links" role="list">
                @foreach ($associations as $association)
                    <li><a href="{{ route('field-officer.associations.show', $association) }}">{{ $association->name }}</a></li>
                @endforeach
            </ul>
        </section>
    @elseif ($associations->isNotEmpty())
        <div class="admin-record-sections">
            @foreach ($associations as $association)
                <section class="workspace-card admin-record-panel" id="association-{{ $association->id }}">
                    <h2><a href="{{ route('field-officer.associations.show', $association) }}">{{ $association->name }}</a></h2>
                    <p>{{ $association->barangay->name }}, {{ $association->barangay->municipality->name }}</p>
                    <nav class="flex flex-wrap gap-4" aria-label="{{ $association->name }} records">
                        <a href="{{ route('field-officer.projects.create', ['association' => $association->id]) }}">New project</a>
                        <a href="{{ route('field-officer.workspace.association-officers', ['association' => $association->id]) }}">Association Officers</a>
                        <a href="{{ route('field-officer.associations.members.index', $association) }}">Member roster</a>
                        <a href="{{ route('membership-applications.index', $association) }}">Review membership applications</a>
                    </nav>
                    @if ($association->projects->isNotEmpty())
                        <ul>
                            @foreach ($association->projects as $project)
                                <li><a href="{{ route('field-officer.projects.show', $project) }}">{{ $project->project_name }}</a></li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endforeach
        </div>
    @else
        <p class="admin-record-empty">You have no current association assignments.</p>
    @endif
@endsection
