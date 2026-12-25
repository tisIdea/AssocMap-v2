@extends('layouts.member')
@section('title', $membership->association->name)
@section('content')
    <p><a href="{{ route('member.index') }}">Back to my memberships</a></p>
    <h1>{{ $membership->association->name }}</h1>
    <x-admin.feedback />
    <nav aria-label="Association workspace" class="flex flex-wrap gap-4">
        <a href="{{ route('member.activities', $membership->association_id) }}">Association Activities</a>
        @if (array_intersect(['secretary', 'president', 'vice_president'], $positions))
            <a href="{{ route('member.meetings', $membership->association_id) }}">Manage meetings</a>
        @endif
        @if (array_intersect(['president', 'vice_president'], $positions))
            <a href="{{ route('membership-applications.index', $membership->association_id) }}">Membership applications</a>
        @endif
    </nav>
    @if (in_array('president', $positions, true))
        @php
            $intake = app(\App\Services\MembershipIntake::class);
            $applicationsOpen = $intake->isOpen($membership->association);
            $intakeClosed = $intake->closedAt($membership->association) !== null;
        @endphp
        <form method="POST" action="{{ route('membership-applications.open', $membership->association_id) }}" class="workspace-card admin-record-panel">
            @csrf
            @method('PATCH')
            <h2>New membership applications</h2>
            <p>Applications are {{ $applicationsOpen ? 'open' : 'closed' }}.</p>
            @if ($intakeClosed)
                <p class="text-sm">The qualifying meeting cutoff has passed.</p>
            @else
                <button class="workspace-button" name="open" value="{{ $applicationsOpen ? '0' : '1' }}">
                    {{ $applicationsOpen ? 'Close applications' : 'Open applications' }}
                </button>
            @endif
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
    <section class="workspace-card admin-record-panel">
        <h2>Association projects</h2>
        @forelse ($projects as $project)
            <article class="my-4">
                <h3>{{ $project->project_name }}</h3>
                <ul>
                    <li><a href="{{ route('projects.issues.index', $project) }}">Project issues and reports</a></li>
                    @if (in_array('treasurer', $positions, true))
                        <li><a href="{{ route('projects.production', $project) }}">Production monitoring</a></li>
                    @endif
                    @if (in_array('secretary', $positions, true))
                        <li><a href="{{ route('member.training-attendance', $project) }}">Training attendance</a></li>
                    @endif
                </ul>
            </article>
        @empty
            <p>No association projects recorded.</p>
        @endforelse
        <x-admin.record-pagination :records="$projects" label="Association project pages" />
    </section>
@endsection
