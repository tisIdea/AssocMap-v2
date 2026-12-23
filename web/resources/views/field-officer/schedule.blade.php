@extends('layouts.field-officer')

@section('title', 'Training')

@section('content')
    <p><a href="{{ route('field-officer.projects.show', $project) }}">Back to {{ $project->project_name }}</a></p>
    <h1>Training</h1>
    <nav aria-label="Project records" class="flex flex-wrap gap-4">
        <a href="{{ route('projects.inputs', $project) }}">Project Inputs</a>
        <a href="{{ route('field-officer.workspace.schedules', ['project' => $project->id, 'type' => 'trainings']) }}">Open Schedules</a>
    </nav>
    <section class="workspace-card admin-record-panel">
        <ul class="admin-record-list">
            @forelse ($selected ? collect([$selected]) : $records as $record)
                <li class="admin-record-row">
                    <div>
                        <strong>{{ $record->title }}</strong>
                        <p>{{ $record->activity_date }} &middot; {{ \App\Services\ProjectTrainingRecords::label($record->status, $record->activity_date) }}</p>
                        @if ($record->location)<p>{{ $record->location }}</p>@endif
                        <a href="{{ route('field-officer.workspace.schedules', ['project' => $project->id, 'type' => 'trainings', 'training' => $record->id, 'date' => $record->activity_date]) }}">View details</a>
                    </div>
                </li>
            @empty
                <li>No training sessions recorded.</li>
            @endforelse
        </ul>
        @unless ($selected)
            <x-admin.record-pagination :records="$records" label="Training pages" />
        @endunless
    </section>
@endsection
