@extends($fieldOfficer ? 'layouts.field-officer' : 'layouts.admin')

@section('title', 'Association roster')

@section('content')
    @php($associationRoutes = $fieldOfficer ? 'field-officer.associations' : 'admin.associations')
    <x-admin.page-header title="Association roster" :description="$association->name"
        :back="route($associationRoutes.'.show', $association)" back-label="Back to association" />

    @if ($fieldOfficer && $association->initial_roster_pending)
        <p><a class="workspace-button" href="{{ route('field-officer.associations.roster.create', $association) }}">Import initial roster</a></p>
    @endif
    @if ($memberships->isNotEmpty())
        <x-admin.record-table label="Association roster" class="admin-compact-table">
                <thead>
                    <tr>
                        <th scope="col">Member</th>
                        <th scope="col">Joined</th>
                        <th scope="col">Ended</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($memberships as $membership)
                        <tr>
                            <th scope="row">
                                <a href="{{ route($associationRoutes.'.members.edit', [$association, $membership]) }}">{{ implode(' ', array_filter([$membership->first_name, $membership->middle_name, $membership->last_name])) }}</a>
                                <small>Member #{{ $membership->id }}</small>
                            </th>
                            <td data-label="Joined">{{ $membership->joined_on->toDateString() }}</td>
                            <td data-label="Ended">{{ $membership->ended_on?->toDateString() ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
        </x-admin.record-table>
    @else
        <p class="admin-record-empty">No roster entries have been recorded.</p>
    @endif

    @if ($memberships->previousPageUrl() || $memberships->nextPageUrl())
        <nav class="association-pagination" aria-label="Roster pages">
            @if ($memberships->previousPageUrl())
                <a href="{{ $memberships->previousPageUrl() }}" rel="prev">Previous</a>
            @endif
            <span>Page {{ $memberships->currentPage() }}</span>
            @if ($memberships->nextPageUrl())
                <a href="{{ $memberships->nextPageUrl() }}" rel="next">Next</a>
            @endif
        </nav>
    @endif
@endsection
