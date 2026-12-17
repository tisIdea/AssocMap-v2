@extends($fieldOfficer ? 'layouts.field-officer' : 'layouts.admin')

@section('title', 'Member Roster')
@section('admin-mobile-context', 'Member Roster')
@section('main-class', 'staff-roster')

@section('content')
    @php
        $associationRoutes = $fieldOfficer ? 'field-officer.associations' : 'admin.associations';
        $rosterUrl = route($associationRoutes.'.members.index', $association);
    @endphp

    <x-admin.page-header title="Member Roster" :description="$association->name"
        :back="route($associationRoutes.'.show', $association)" back-label="← Back to Association Overview" class="staff-roster-heading">
        @if ($fieldOfficer)
            <a class="workspace-button workspace-button-secondary" href="{{ route('membership-applications.index', $association) }}">Applicant Attendance</a>
            @if ($association->initial_roster_pending)
                <a class="workspace-button" href="{{ route('field-officer.associations.roster.create', $association) }}">Import initial roster</a>
            @endif
        @endif
    </x-admin.page-header>

    <form method="GET" action="{{ $rosterUrl }}" class="admin-area-filters staff-roster-filters" role="search" aria-label="Filter association members">
        <div class="admin-field">
            <label for="roster-association">Established Association</label>
            <select name="association_id" id="roster-association">
                @foreach ($associations as $option)
                    <option value="{{ $option->id }}" @selected($option->id === $association->id)>{{ $option->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="admin-field">
            <label for="roster-search">Search Member</label>
            <div class="admin-area-search">
                <x-icon name="search" width="16" height="16" />
                <input id="roster-search" name="q" type="search" maxlength="100" value="{{ $search }}" placeholder="Search by name or RSBSA…">
            </div>
        </div>
        <div class="admin-field">
            <label for="roster-status">Member Status</label>
            <select name="status" id="roster-status">
                <option value="">All Statuses</option>
                <option value="active" @selected($status === 'active')>Active</option>
                <option value="ended" @selected($status === 'ended')>Ended</option>
            </select>
        </div>
        <label class="staff-roster-checkbox"><input type="checkbox" name="joined_this_month" value="1" @checked($joinedThisMonth)> Joined this month</label>
        <div class="admin-field">
            <label for="roster-sort">Sort by</label>
            <select id="roster-sort" name="sort">
                @foreach ($sortOptions as $value => $label)
                    <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="admin-record-actions">
            <button class="workspace-button workspace-button-secondary" type="submit">Apply filters</button>
                @if ($search !== '' || $status !== '' || $joinedThisMonth || $sort !== 'name')
                <a href="{{ $rosterUrl }}">Clear filters</a>
            @endif
        </div>
        <p class="admin-area-total">Showing {{ number_format($memberships->count()) }} of {{ number_format($memberships->total()) }} records</p>
    </form>

    <section class="staff-roster-panel" aria-label="Association roster">
        @if ($memberships->isNotEmpty())
            <x-admin.record-table label="Association roster" class="admin-compact-table staff-roster-table">
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col">Member Name</th>
                        <th scope="col">Role</th>
                        <th scope="col">Joined On</th>
                        <th scope="col">Status</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach ($memberships as $membership)
                        @php
                            $name = implode(' ', array_filter([$membership->first_name, $membership->middle_name, $membership->last_name]));
                            $ended = $membership->ended_on && $membership->ended_on->toDateString() <= $today;
                            $active = ! $ended && $membership->joined_on->toDateString() <= $today;
                            $memberUrl = route($associationRoutes.'.members.edit', [$association, $membership]);
                        @endphp
                        <tr role="row">
                            <th scope="row" role="rowheader">
                                <a href="{{ $memberUrl }}">{{ $name }}</a>
                                @if ($ended)
                                    <small>Ended {{ $membership->ended_on->format('M j, Y') }}</small>
                                @endif
                            </th>
                            <td role="cell" class="staff-roster-role">{{ $roles->get($membership->id, 'Member') }}</td>
                            <td role="cell" class="staff-roster-joined"><span class="staff-roster-mobile-label">Joined </span><time datetime="{{ $membership->joined_on->toDateString() }}">{{ $membership->joined_on->format('M j, Y') }}</time></td>
                            <td role="cell" class="staff-roster-status"><x-admin.status :active="$active">{{ $active ? 'Active' : ($ended ? 'Ended' : 'Upcoming') }}</x-admin.status></td>
                            <td role="cell" class="staff-roster-actions"><a href="{{ $memberUrl }}" aria-label="Edit {{ $name }}">Edit</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.record-table>
        @else
            <p class="admin-record-empty">{{ $search !== '' || $status !== '' || $joinedThisMonth ? 'No members match these filters.' : 'No roster entries have been recorded.' }}</p>
        @endif
        <footer class="staff-roster-footer">
            <p>{{ number_format($association->active_memberships_count) }} active · {{ number_format($association->ended_memberships_count) }} ended</p>
            <x-admin.record-pagination :records="$memberships" label="Roster pages" />
        </footer>
    </section>
@endsection
