@extends('layouts.field-officer')

@section('title', 'Association Management')
@section('workspace-context-label', 'Field Officer workspace')
@section('main-class', 'admin-association-page field-association-register')

@section('content')
    <x-admin.page-header title="Association Management"
        description="Review your assigned associations, registration details, and member rosters."
        class="admin-association-heading" />

    @include('field-officer.association-navigation', ['assignedAssociations' => $associations])

    <div class="admin-association-summary" id="field-association-panel" role="tabpanel" aria-labelledby="field-association-current-tab">
        <section class="admin-association-summary-card">
            <h2>Assigned Associations</h2>
            <strong>{{ number_format($associations->count()) }}</strong>
        </section>
        <section class="admin-association-summary-card">
            <h2>Current Members</h2>
            <strong>{{ number_format($associations->sum('member_count')) }}</strong>
        </section>
        <section class="admin-association-summary-card">
            <h2>Initial Rosters Pending</h2>
            <strong>{{ number_format($associations->where('initial_roster_pending', true)->count()) }}</strong>
        </section>
        <section class="admin-association-summary-card">
            <h2>Assigned Field Officer</h2>
            <strong>{{ trim($officer->first_name.' '.$officer->last_name) }}</strong>
        </section>
    </div>

    <section class="workspace-card admin-record-panel field-association-results" aria-labelledby="assigned-associations-heading">
        <div class="admin-record-panel-heading">
            <h2 id="assigned-associations-heading">Assigned Associations ({{ $associations->count() }})</h2>
            <p>Select an association to see its details and roster.</p>
        </div>
        @if ($associations->isNotEmpty())
            <x-admin.record-table label="Assigned associations" class="field-association-table">
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col">Association</th><th scope="col">Municipality &amp; Barangay</th><th scope="col">President</th>
                        <th scope="col">Members</th><th scope="col">Active Projects</th><th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach ($associations as $association)
                        <tr role="row">
                            <th scope="row" role="rowheader"><a href="{{ route('field-officer.associations.show', $association) }}">{{ $association->name }}</a></th>
                            <td role="cell" class="field-association-area">{{ $association->barangay->municipality->name }} · {{ $association->barangay->name }}</td>
                            <td role="cell" class="field-association-president">
                                {{ $association->currentPresidentTerm?->membership?->full_name ?? 'No President recorded' }}
                            </td>
                            <td role="cell" class="field-association-member-count">
                                <a href="{{ route('field-officer.associations.members.index', $association) }}"
                                    aria-label="View {{ $association->name }} roster">{{ number_format($association->member_count) }} <span class="field-association-mobile-label">members</span></a>
                            </td>
                            <td role="cell" class="field-association-project-count">
                                @php($activeProjects = $association->active_projects_count ?? 0)
                                {{ number_format($activeProjects) }} <span class="field-association-mobile-label">active {{ Str::plural('project', $activeProjects) }}</span>
                            </td>
                            <td role="cell" class="field-association-action">
                                <a href="{{ route('field-officer.associations.show', $association) }}" aria-label="View details for {{ $association->name }}">View details <span aria-hidden="true">→</span></a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.record-table>
        @else
            <p class="admin-record-empty">You have no current association assignments.</p>
        @endif
    </section>
@endsection
