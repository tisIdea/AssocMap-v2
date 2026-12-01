@extends('layouts.admin')

@section('title', 'Association roster')

@section('content')
    <header class="dashboard-heading">
        <div>
            <h1>Association roster</h1>
            <p>{{ $association->name }}</p>
        </div>
        <a href="{{ route('admin.associations.show', $association) }}">Back to association</a>
    </header>

    @if ($memberships->isEmpty())
        <p>No members on this page.</p>
    @else
        <div class="association-table-wrapper" role="region" aria-label="Association roster" tabindex="0">
            <table class="association-table">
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
                            <td>{{ $membership->joined_on->toDateString() }}</td>
                            <td>{{ $membership->ended_on?->toDateString() ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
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
