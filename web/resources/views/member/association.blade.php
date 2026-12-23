@extends('layouts.member')
@section('title', $membership->association->name)
@section('content')
    <p><a href="{{ route('member.index') }}">Back to my memberships</a></p>
    <h1>{{ $membership->association->name }}</h1>
    <x-admin.feedback />
    <nav aria-label="Association workspace" class="flex flex-wrap gap-4">
        <a href="{{ route('member.activities', $membership->association_id) }}">Association Activities</a>
        <a href="{{ route('member.associations.roster', $membership->association_id) }}">View roster</a>
        @if (array_intersect(['secretary', 'president'], $positions))
            <a href="{{ route('member.meetings', $membership->association_id) }}">Manage meetings</a>
        @endif
        @if (array_intersect(['president', 'vice_president'], $positions))
            <a href="{{ route('membership-applications.index', $membership->association_id) }}">Membership applications</a>
        @endif
    </nav>
    @if (in_array('president', $positions, true))
        <form method="POST" action="{{ route('membership-applications.open', $membership->association_id) }}" class="workspace-card admin-record-panel">
            @csrf
            @method('PATCH')
            <h2>New membership applications</h2>
            <p>Applications are {{ $membership->association->membership_applications_open ? 'open' : 'closed' }}.</p>
            <button class="workspace-button" name="open" value="{{ $membership->association->membership_applications_open ? '0' : '1' }}">
                {{ $membership->association->membership_applications_open ? 'Close applications' : 'Open applications' }}
            </button>
        </form>
    @endif
    <section class="workspace-card admin-record-panel">
        <h2>Current positions</h2>
        @forelse ($positions as $position)
            <p>{{ str($position)->replace('_', ' ')->title() }}</p>
        @empty
            <p>Member</p>
        @endforelse
    </section>
    <section class="workspace-card admin-record-panel" aria-labelledby="association-projects">
        <div class="admin-record-panel-heading">
            <h2 id="association-projects">Association projects</h2>
            <a class="admin-record-name" href="{{ route('member.workspace.projects', ['association_id' => $membership->association_id]) }}">View all projects</a>
        </div>
        @if ($projectCounts->isEmpty())
            <p class="admin-record-empty">No projects have been registered for this association.</p>
        @else
            <dl class="admin-record-facts">
                @foreach (\App\Models\ProjectStatus::cases() as $status)
                    <div><dt>{{ $status->value }}</dt><dd>{{ $projectCounts->get($status->value, 0) }}</dd></div>
                @endforeach
            </dl>
        @endif
    </section>
@endsection
