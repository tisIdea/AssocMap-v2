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
    @if ($projects->isNotEmpty() || $projects->hasPages())
    <section class="workspace-card admin-record-panel">
        <h2>Association projects</h2>
        @foreach ($projects as $project)
            <article class="my-4">
                <h3>{{ $project->project_name }}</h3>
                <ul>
                    <li><a href="{{ route('projects.issues.index', $project) }}">Project issues and reports</a></li>
                    @if (array_intersect(['treasurer', 'secretary'], $positions))
                        <li><a href="{{ route('projects.production', $project) }}">Production monitoring</a></li>
                    @endif
                    @if (in_array('secretary', $positions, true))
                        <li><a href="{{ route('projects.inputs', $project) }}">Project Inputs</a></li>
                        <li><a href="{{ route('projects.site-readiness', $project) }}">Site Progress</a></li>
                        <li><a href="{{ route('member.training-attendance', $project) }}">Training attendance</a></li>
                    @endif
                </ul>
            </article>
        @endforeach
        <x-admin.record-pagination :records="$projects" label="Association project pages" />
    </section>
    @endif
@endsection
