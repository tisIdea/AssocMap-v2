@extends('layouts.admin')

@section('title', 'Member Management')

@section('content')
    <header class="dashboard-heading">
        <div>
            <h1>Member Management</h1>
            <p>Browse the member register across all associations.</p>
        </div>
    </header>

    <section class="workspace-card admin-record-panel" aria-label="Member register summary">
        <div class="admin-record-panel-heading">
            <h2>Member register</h2>
            <p>{{ number_format($summary['total']) }} total · {{ number_format($summary['current']) }} current · {{ number_format($summary['ended']) }} ended</p>
        </div>
        <form class="admin-record-filters" method="GET" action="{{ route('admin.members.index') }}">
            <label>
                Search members or associations
                <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Name, ID number, association">
            </label>
            <label>
                Membership status
                <select name="state">
                    <option value="current" @selected($state === 'current')>Current</option>
                    <option value="ended" @selected($state === 'ended')>Ended</option>
                    <option value="all" @selected($state === 'all')>All</option>
                </select>
            </label>
            <button class="workspace-button" type="submit">Apply filters</button>
            @if ($search !== '' || $state !== 'current')
                <a href="{{ route('admin.members.index') }}">Clear</a>
            @endif
        </form>

        @if ($memberships->isEmpty())
            <p class="admin-record-empty">No members match the selected filters.</p>
        @else
            <ul class="admin-record-list" role="list">
                @foreach ($memberships as $membership)
                    <li class="admin-record-row">
                        <a class="admin-record-name" href="{{ route('admin.members.show', $membership) }}">
                            {{ implode(' ', array_filter([$membership->first_name, $membership->middle_name, $membership->last_name])) }}
                        </a>
                        <p>{{ $membership->association?->name ?? 'Association unavailable' }} · Member #{{ $membership->id }}</p>
                        <small>{{ $membership->ended_on ? 'Ended '.$membership->ended_on->toDateString() : 'Current member' }}</small>
                    </li>
                @endforeach
            </ul>
        @endif
        <x-admin.record-pagination :records="$memberships" label="Member register pages" />
    </section>
@endsection
