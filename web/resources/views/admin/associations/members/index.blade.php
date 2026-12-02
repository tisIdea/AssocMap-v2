@extends('layouts.admin')

@section('title', 'Association roster')

@section('content')
    <x-admin.page-header title="Association roster" :description="$association->name"
        :back="route('admin.associations.show', $association)" back-label="Back to association" />

    @if ($memberships->isEmpty())
        <p>No members on this page.</p>
    @else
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
                                <a href="{{ route('admin.associations.members.edit', [$association, $membership]) }}">{{ implode(' ', array_filter([$membership->first_name, $membership->middle_name, $membership->last_name])) }}</a>
                                <small>Member #{{ $membership->id }}</small>
                            </th>
                            <td data-label="Joined">{{ $membership->joined_on->toDateString() }}</td>
                            <td data-label="Ended">{{ $membership->ended_on?->toDateString() ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
        </x-admin.record-table>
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
