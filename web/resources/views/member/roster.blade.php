@extends('layouts.member')
@use('App\Models\AssociationPosition')
@section('title', 'Association roster')
@section('main-class', 'member-roster')
@push('styles')
    @vite('resources/css/admin/dashboard.css')
@endpush
@section('content')
    <x-admin.page-header title="Association roster" :description="$association->name"
        :back="route('member.associations.show', $association)" back-label="Back to association" />
    <x-admin.feedback />
    @if ($manageLifecycle)
        <p><a class="workspace-button workspace-button-secondary" href="{{ route('member.associations.roster', ['association' => $association, ...($archived ? [] : ['status' => 'archived'])]) }}">
            {{ $archived ? 'Current members' : 'Archived members' }}
        </a></p>
    @endif
    <div class="system-users">
        <form class="workspace-card user-filters" role="search" action="{{ route('member.associations.roster', $association) }}">
            @if ($archived)
                <input type="hidden" name="status" value="archived">
            @endif
            <input name="q" type="search" maxlength="150" aria-label="Search by member name" placeholder="Search by member name" value="{{ $filters['q'] ?? '' }}">
            <select name="position" aria-label="Current position">
                <option value="">All positions</option>
                @foreach (AssociationPosition::cases() as $position)
                    @if (in_array($position->value, $options, true) || ($filters['position'] ?? '') === $position->value)
                        <option value="{{ $position->value }}" @selected(($filters['position'] ?? '') === $position->value)>{{ $position->label() }}</option>
                    @endif
                @endforeach
            </select>
            <button class="workspace-button">Apply filters</button>
            <a class="workspace-button workspace-button-secondary" href="{{ route('member.associations.roster', $association) }}">Reset</a>
        </form>
        @if ($members->isEmpty())
            <p class="workspace-card admin-record-panel">{{ $archived ? 'No memberships await restoration.' : 'No current members match these filters.' }}</p>
        @else
            <x-admin.record-table :label="$archived ? 'Archived association members' : 'Current association members'" class="member-roster-table">
                <thead><tr><th scope="col">Member name</th><th scope="col">{{ $archived ? 'Archived on' : 'Current position' }}</th>@if ($manageLifecycle)<th scope="col">Membership</th>@endif</tr></thead>
                <tbody>
                    @foreach ($members as $member)
                        <tr>
                            <th scope="row">{{ $member->full_name }}</th>
                            <td><x-admin.status>{{ $archived ? $member->archived_on->toDateString() : $positions->get($member->id, 'Member') }}</x-admin.status></td>
                            @if ($manageLifecycle)
                                <td>
                                    @if ($archived && $member->ended_on->toDateString() > now('Asia/Manila')->toDateString())
                                        Available {{ $member->ended_on->toDateString() }} (Manila)
                                    @elseif ($archived || $member->id !== $resolvedMembership->id)
                                        <details>
                                            <summary>{{ $archived ? 'Restore membership' : 'Archive membership' }}</summary>
                                            <form class="admin-stacked-form" method="POST" action="{{ route('member.associations.roster.lifecycle', [$association, $member]) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="action" value="{{ $archived ? 'restore' : 'archive' }}">
                                                @if ($archived)
                                                    <p>The member returns without an officer position.</p>
                                                @else
                                                    <label>Reason <textarea name="reason" required maxlength="500" rows="2"></textarea></label>
                                                @endif
                                                <button class="workspace-button">{{ $archived ? 'Restore as Member' : 'Confirm archive' }}</button>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.record-table>
        @endif
        <x-admin.record-pagination :records="$members" label="Roster pages" />
    </div>
@endsection
