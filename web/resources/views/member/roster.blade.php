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
    <div class="system-users">
        <form class="workspace-card user-filters" role="search" action="{{ route('member.associations.roster', $association) }}">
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
            <p class="workspace-card admin-record-panel">No current members match these filters.</p>
        @else
            <x-admin.record-table label="Current association members" class="member-roster-table">
                <thead><tr><th scope="col">Member name</th><th scope="col">Current position</th></tr></thead>
                <tbody>
                    @foreach ($members as $member)
                        <tr>
                            <th scope="row">{{ $member->full_name }}</th>
                            <td><x-admin.status>{{ $positions->get($member->id, 'Member') }}</x-admin.status></td>
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.record-table>
        @endif
        <x-admin.record-pagination :records="$members" label="Roster pages" />
    </div>
@endsection
