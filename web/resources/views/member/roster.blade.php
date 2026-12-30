@extends('layouts.member')
@use('App\Models\AssociationPosition')
@section('title', 'Association roster')
@section('main-class', 'member-roster')
@push('styles')
    @vite('resources/css/admin/dashboard.css')
@endpush
@section('content')
    @php
        $currentUrl = route('member.associations.roster', $association);
        $archivedUrl = route('member.associations.roster', ['association' => $association, 'status' => 'archived']);
        $roleLabel = $archived ? 'Archived on' : 'Current position';
    @endphp
    <x-admin.page-header title="Association members" :description="$association->name"
        :back="route('member.associations.show', $association)" back-label="Back to association">
        <span class="admin-record-note">{{ $members->total() }} {{ Str::plural('member', $members->total()) }}</span>
    </x-admin.page-header>
    <x-admin.feedback />
    @if ($manageLifecycle)
        <nav class="workspace-card workspace-tabs" aria-label="Membership status">
            <a href="{{ $currentUrl }}" @unless ($archived) aria-current="page" @endunless>Current members</a>
            <a href="{{ $archivedUrl }}" @if ($archived) aria-current="page" @endif>Archived members</a>
        </nav>
    @endif
    <div class="system-users">
        <form class="workspace-card user-filters" role="search" action="{{ $currentUrl }}">
            @if ($archived)
                <input type="hidden" name="status" value="archived">
            @endif
            <input name="q" type="search" maxlength="150" aria-label="Search by member name" placeholder="Search by member name" value="{{ $filters['q'] ?? '' }}">
            @unless ($archived)
                <select name="position" aria-label="Current position">
                    <option value="">All positions</option>
                    @foreach (AssociationPosition::cases() as $position)
                        @if (in_array($position->value, $options, true) || ($filters['position'] ?? '') === $position->value)
                            <option value="{{ $position->value }}" @selected(($filters['position'] ?? '') === $position->value)>{{ $position->label() }}</option>
                        @endif
                    @endforeach
                </select>
            @endunless
            <button class="workspace-button">Apply filters</button>
            <a class="workspace-button workspace-button-secondary" href="{{ $archived ? $archivedUrl : $currentUrl }}">Reset</a>
        </form>
        @if ($members->isEmpty())
            <p class="workspace-card admin-record-panel">{{ $archived ? 'No archived members match these filters.' : 'No current members match these filters.' }}</p>
        @else
            <x-admin.record-table :label="$archived ? 'Archived association members' : 'Current association members'" class="user-table member-roster-table">
                <thead>
                    <tr>
                        <th scope="col">Member name</th>
                        <th scope="col">Age</th>
                        <th scope="col">{{ $roleLabel }}</th>
                        <th scope="col">Membership</th>
                        @if ($manageLifecycle)<th scope="col">Actions</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($members as $member)
                        <tr>
                            <th scope="row">{{ $member->full_name }}</th>
                            <td data-label="Age">{{ $member->ageOn($today) ?? 'Not recorded' }}</td>
                            <td data-label="{{ $roleLabel }}">{{ $archived ? $member->archived_on->format('M j, Y') : $positions->get($member->id, 'Member') }}</td>
                            <td class="user-state"><x-admin.status :active="! $archived">{{ $archived ? 'Inactive' : 'Active' }}</x-admin.status></td>
                            @if ($manageLifecycle)
                                <td>
                                    @if ($archived && $member->ended_on->toDateString() > $today->toDateString())
                                        Available {{ $member->ended_on->toDateString() }} (Manila)
                                    @elseif ($archived)
                                        <form method="POST" action="{{ route('member.associations.roster.lifecycle', [$association, $member]) }}" data-workflow-form>
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="action" value="restore">
                                            <x-membership-confirm label="Restore member" :heading="'Restore '.$member->full_name.'?'"
                                                :aria-label="'Restore member '.$member->full_name">
                                                <p>They will return as a Member without an officer position.</p>
                                                <p>Previously active accounts regain access automatically. Suspended accounts and pending activations stay unchanged.</p>
                                            </x-membership-confirm>
                                        </form>
                                    @elseif ($member->id !== $resolvedMembership->id)
                                        <details>
                                            <summary class="workspace-button workspace-button-secondary">Archive membership<span class="workspace-sr-only"> for {{ $member->full_name }}</span></summary>
                                            <form class="admin-stacked-form" method="POST" action="{{ route('member.associations.roster.lifecycle', [$association, $member]) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="action" value="archive">
                                                <label>Reason <textarea name="reason" required maxlength="500" rows="2"></textarea></label>
                                                <button class="workspace-button">Confirm archive</button>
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
