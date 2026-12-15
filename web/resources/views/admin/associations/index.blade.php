@extends('layouts.admin')

@section('title', 'Associations')

@section('content')
    <header class="dashboard-heading">
        <div>
            <h1>Associations</h1>
        </div>
        <a class="workspace-button" href="{{ route('admin.associations.create') }}"><x-workspace-icon name="plus" /> Register Association</a>
    </header>

    <section class="workspace-card admin-record-panel" aria-labelledby="associations-heading">
        <x-admin.record-filters :action="route('admin.associations.index')" :search="$search" label="Search by association, municipality, or barangay" />

        <div class="admin-record-panel-heading">
            <h2 id="associations-heading">Association register</h2>
            <p>{{ $associations->total() }} {{ Str::plural('association', $associations->total()) }}</p>
        </div>
        @if ($associations->isEmpty())
            <p class="admin-record-empty">{{ $search !== '' ? 'No associations match your search.' : 'No associations have been registered yet.' }}</p>
        @else
            <x-admin.record-table label="Association register" class="admin-compact-table">
                <thead>
                    <tr>
                        <th scope="col">Association</th>
                        <th scope="col">Municipality and barangay</th>
                        <th scope="col">Field Officer</th>
                        <th scope="col">President</th>
                        <th scope="col">Current members</th>
                        <th scope="col">Roster status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($associations as $association)
                        @php
                            $officer = $association->currentFieldAssignment?->officer;
                            $president = $association->currentPresidentTerm?->membership;
                        @endphp
                        <tr>
                            <th scope="row"><a href="{{ route('admin.associations.show', $association) }}">{{ $association->name }}</a></th>
                            <td data-label="Municipality and barangay">{{ $association->barangay->municipality->name }}, {{ $association->barangay->name }}</td>
                            <td data-label="Field Officer">{{ $officer ? trim($officer->first_name.' '.$officer->last_name) : 'No current officer' }}</td>
                            <td data-label="President">{{ $president ? trim($president->first_name.' '.$president->last_name) : 'No President recorded' }}</td>
                            <td data-label="Current members">{{ number_format($association->member_count) }}</td>
                            <td data-label="Roster status"><x-admin.status :active="! $association->initial_roster_pending">{{ $association->initial_roster_pending ? 'Roster pending' : 'Roster available' }}</x-admin.status></td>
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.record-table>
        @endif
        <x-admin.record-pagination :records="$associations" label="Association register pages" />
    </section>
@endsection
