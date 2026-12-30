@extends('layouts.member')
@section('title', $title)
@push('styles')
    @vite('resources/css/admin/dashboard.css')
@endpush
@section('content')
    <x-admin.page-header :title="$title" description="Choose a project to report an issue or review previous reports.">
        <span class="admin-record-note">{{ $rows->total() }} {{ Str::plural('project', $rows->total()) }}</span>
    </x-admin.page-header>
    <x-admin.feedback />
    <div class="system-users">
        @if ($rows->isEmpty())
            <p class="workspace-card admin-record-panel">
                {{ $rows->total() ? 'No projects on this page.' : 'There are no projects available for your association yet.' }}
            </p>
        @else
            <x-admin.record-table label="Projects and issue reporting" class="user-table">
                <thead>
                    <tr>
                        <th scope="col">Project</th>
                        <th scope="col">Association</th>
                        <th scope="col">Project status</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as ['project' => $project, 'canReport' => $canReport])
                        @php($params = ['project' => $project, 'tab' => 'issues'])
                        <tr>
                            <th scope="row">{{ $project->project_name }}<div class="admin-record-note">{{ $project->project_code }}</div></th>
                            <td data-label="Association">{{ $project->association->name }}</td>
                            <td class="user-state"><x-project-status :status="$project->workflow_status" /></td>
                            <td>
                                <div class="admin-record-actions">
                                    @if ($canReport)
                                        <a class="workspace-button" href="{{ route('member.projects.show', $params + ['report' => 1]) }}"
                                            aria-label="Report issue for {{ $project->project_name }}">Report issue</a>
                                    @endif
                                    <a class="workspace-button workspace-button-secondary" href="{{ route('member.projects.show', $params) }}"
                                        aria-label="View issues for {{ $project->project_name }}">View issues</a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.record-table>
        @endif
        <x-admin.record-pagination :records="$rows" label="Project pages" />
    </div>
@endsection
