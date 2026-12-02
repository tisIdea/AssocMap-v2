@extends('layouts.field-officer')
@section('title', 'Assigned associations')
@section('content')
    <h1>Assigned associations</h1>
    <div class="admin-record-sections">
        @forelse ($associations as $association)
            <section class="workspace-card admin-record-panel">
                <h2>{{ $association->name }}</h2>
                <p>{{ $association->barangay->name }}, {{ $association->barangay->municipality->name }}</p>
                <p><a href="{{ route('membership-applications.index', $association) }}">Review membership applications</a></p>
                <ul>
                    @forelse ($association->projects as $project)
                        <li><a href="{{ route('field-officer.projects.show', $project) }}">{{ $project->project_name }}</a></li>
                    @empty
                        <li>No active projects.</li>
                    @endforelse
                </ul>
            </section>
        @empty
            <p>You have no current assignments.</p>
        @endforelse
    </div>
@endsection
