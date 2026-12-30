@props(['memberships', 'association', 'editRoute', 'roles', 'accountStatuses', 'today'])

@php
    $rosterDate = \Illuminate\Support\Carbon::parse($today, 'Asia/Manila');
@endphp

<x-admin.record-table label="Association roster" class="admin-compact-table staff-roster-table">
    <thead role="rowgroup">
        <tr role="row">
            <th scope="col">Member Name</th>
            <th scope="col">Age</th>
            <th scope="col">Role</th>
            <th scope="col">Joined On</th>
            <th scope="col">Status</th>
            <th scope="col">Account Status</th>
            <th scope="col">Actions</th>
        </tr>
    </thead>
    <tbody role="rowgroup">
        @foreach ($memberships as $membership)
            @php
                $name = $membership->full_name;
                $ended = $membership->archived_on || ($membership->ended_on && $membership->ended_on->toDateString() <= $today);
                $active = ! $ended && $membership->joined_on->toDateString() <= $today;
                $accountStatus = $accountStatuses[$membership->id];
                $memberUrl = route($editRoute, [$association, $membership]);
            @endphp
            <tr role="row">
                <th scope="row" role="rowheader">
                    <a href="{{ $memberUrl }}">{{ $name }}</a>
                    <small>FishR: {{ $membership->fishr_number ?: 'Not recorded' }}</small>
                    @if ($ended)
                        <small>{{ $membership->archived_on ? 'Archived' : 'Ended' }} {{ ($membership->archived_on ?? $membership->ended_on)->format('M j, Y') }}</small>
                    @endif
                </th>
                <td role="cell" class="staff-roster-age"><span class="staff-roster-mobile-label">Age </span>{{ $membership->ageOn($rosterDate) ?? 'Not recorded' }}</td>
                <td role="cell" class="staff-roster-role">{{ $roles->get($membership->id, 'Member') }}</td>
                <td role="cell" class="staff-roster-joined"><span class="staff-roster-mobile-label">Joined </span><time datetime="{{ $membership->joined_on->toDateString() }}">{{ $membership->joined_on->format('M j, Y') }}</time></td>
                <td role="cell" class="staff-roster-status"><x-admin.status :active="$active">{{ $active ? 'Active' : ($ended ? 'Ended' : 'Upcoming') }}</x-admin.status></td>
                <td role="cell" class="staff-roster-account-status">
                    <span class="staff-roster-mobile-label">Account status</span>
                    <x-admin.status :active="$accountStatus === 'Activated'">{{ $accountStatus }}</x-admin.status>
                </td>
                <td role="cell" class="staff-roster-actions"><a href="{{ $memberUrl }}" aria-label="Edit {{ $name }}">Edit</a></td>
            </tr>
        @endforeach
    </tbody>
</x-admin.record-table>
