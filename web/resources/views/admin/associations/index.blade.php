@extends('layouts.admin')

@section('title', 'Association Management')
@section('admin-mobile-context', 'Association Management')
@section('main-class', 'admin-association-page')

@section('content')
    <div class="admin-association-register">
        <header class="admin-association-heading">
            <h1>Association Management</h1>
            <p>View registered associations, their municipalities, assigned Field Officers, Presidents, and active project counts.</p>
        </header>

        <form method="GET" action="{{ route('admin.associations.index') }}" class="admin-area-filters admin-association-filters" role="search" aria-label="Filter associations">
            <div class="admin-field admin-area-search">
                <label for="q" class="workspace-sr-only">Search associations, places, Field Officers, or Presidents</label>
                <x-icon name="search" width="16" height="16" />
                <input type="search" id="q" name="q" value="{{ $search }}" maxlength="100" placeholder="Search association, officer, or president…">
            </div>
            <div class="admin-field">
                <label for="association-municipality" class="workspace-sr-only">Municipality</label>
                <select id="association-municipality" name="municipality_id">
                    <option value="">All Municipalities</option>
                    @foreach ($municipalities as $municipality)
                        <option value="{{ $municipality->id }}" @selected($municipalityId === $municipality->id)>{{ $municipality->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="admin-record-actions">
                <button class="workspace-button workspace-button-secondary" type="submit">Apply filters</button>
                @if ($municipalityId !== null || $search !== '')
                    <a href="{{ route('admin.associations.index') }}">Clear filters</a>
                @endif
            </div>
            <p class="admin-area-total">Showing {{ number_format($associations->total()) }} {{ Str::plural('association', $associations->total()) }}</p>
        </form>

        <a class="workspace-button admin-establish-action" href="{{ route('admin.associations.create') }}">
            <x-workspace-icon name="plus" /> Establish Association
        </a>

        <section class="admin-association-results" aria-label="Association register">
            @if ($associations->isEmpty())
                <p class="admin-record-empty">{{ $search !== '' || $municipalityId !== null ? 'No associations match these filters.' : 'No associations have been registered yet.' }}</p>
            @else
                <x-admin.record-table label="Association register" class="admin-compact-table admin-association-table">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th scope="col">Association name</th>
                            <th scope="col">Municipality</th>
                            <th scope="col">Assigned Field Officer</th>
                            <th scope="col">President</th>
                            <th scope="col">Active projects</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        @foreach ($associations as $association)
                            @php
                                $officer = $association->currentFieldAssignment?->officer;
                                $president = $association->currentPresidentTerm?->membership;
                                $barangay = $association->barangay;
                                $projectCount = $association->active_projects_count;
                            @endphp
                            <tr role="row">
                                <th scope="row" role="rowheader">
                                    <a href="{{ route('admin.associations.show', $association) }}">{{ $association->name }}</a>
                                    <span class="admin-association-place">
                                        <span class="admin-association-acronym">{{ $association->acronym ? $association->acronym.' · ' : '' }}</span>
                                        <span class="admin-association-mobile-place">{{ $barangay->municipality->name }} · </span>Barangay {{ $barangay->name }}
                                    </span>
                                    @if ($association->initial_roster_pending)
                                        <x-admin.status>Roster pending</x-admin.status>
                                    @endif
                                </th>
                                <td role="cell" class="admin-association-municipality">{{ $barangay->municipality->name }}</td>
                                <td role="cell" data-label="Field Officer">{{ $officer ? trim($officer->first_name.' '.$officer->last_name) : 'No current officer' }}</td>
                                <td role="cell" data-label="President">{{ $president ? trim($president->first_name.' '.$president->last_name) : 'No President recorded' }}</td>
                                <td role="cell" class="admin-association-projects">
                                    <span>{{ number_format($projectCount) }}<span class="admin-association-project-unit"> {{ Str::plural('project', $projectCount) }}</span></span>
                                </td>
                                <td role="cell" class="admin-association-row-action">
                                    <a href="{{ route('admin.associations.show', $association) }}" aria-label="View details for {{ $association->name }}">View details <span aria-hidden="true">→</span></a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-admin.record-table>
            @endif
            <x-admin.record-pagination :records="$associations" label="Association register pages" />
        </section>
    </div>
@endsection
