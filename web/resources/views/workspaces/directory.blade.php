@extends('layouts.'.$workspace)

@section('title', $title)

@section('content')
    @if ($page === 'users')
        <x-admin.page-header :title="$title">
            <a class="workspace-button" href="{{ route('admin.invitations.index') }}">Field Officer Invitations</a>
        </x-admin.page-header>
    @else
        <h1>{{ $title }}</h1>
    @endif
    @if ($page === 'reports' && $workspace === 'member')
        <p class="workspace-card admin-record-panel">Reports and analytics are not available in the association workspace yet.</p>
    @endif
    @if ($page === 'projects' && $workspace === 'field-officer')
        <p><a class="workspace-button" href="{{ route('field-officer.projects.create') }}">New project</a></p>
    @endif

    @if ($rows?->isNotEmpty())
        @if ($page === 'projects')
            <nav class="admin-record-tabs" aria-label="Project records">
                <a href="{{ route($workspace.'.workspace.trainings') }}">Trainings</a>
                <a href="{{ route($workspace.'.workspace.program-activities') }}">Program Activities</a>
            </nav>
        @endif
        <div class="workspace-card workspace-directory">
            <ul class="admin-record-list" role="list">
                @foreach ($rows as $row)
                    <li class="admin-record-row">
                        <div>
                            @if ($row['url'] ?? null)
                                <a class="admin-record-name" href="{{ $row['url'] }}">{{ $row['title'] }}</a>
                            @else
                                <strong>{{ $row['title'] }}</strong>
                            @endif
                            @if ($row['detail'] ?? null)<p class="admin-record-note">{{ $row['detail'] }}</p>@endif
                            @if ($row['status'] ?? null)<span class="admin-record-badge">{{ $row['status'] }}</span>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
    @if ($rows)
        <x-admin.record-pagination :records="$rows" :label="$title.' pages'" />
    @endif
@endsection
