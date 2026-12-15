@extends('layouts.field-officer')

@section('title', 'Training')

@section('content')
    <p><a href="{{ route('field-officer.projects.show', $project) }}">Back to {{ $project->project_name }}</a></p>
    <h1>Training</h1>
    <nav aria-label="Project records" class="flex flex-wrap gap-4">
        <a href="{{ route('field-officer.projects.schedule', $project) }}">Project Inputs</a>
        <a href="{{ route('field-officer.projects.schedule', ['project' => $project, 'type' => 'trainings']) }}" aria-current="page">Training</a>
    </nav>
    <x-admin.feedback />

    @if ($project->acceptsMonitoring())
        <section class="workspace-card admin-record-panel">
            <h2>{{ $selected ? 'Update training' : 'Schedule training' }}</h2>
            <form method="POST" action="{{ $selected ? route('field-officer.projects.trainings.update', [$project, $selected->id]) : route('field-officer.projects.trainings.store', $project) }}"
                class="admin-project-form">
                @csrf
                @if ($selected) @method('PUT') @endif
                <x-admin.project-field name="title" label="Training title" :value="$selected?->title" maxlength="150" required />
                @if ($selected?->status === 'completed')
                    <x-admin.project-field name="scheduled_on" label="Scheduled training date" type="date" :value="$selected->scheduled_on" readonly />
                @else
                    <x-admin.project-field name="scheduled_on" label="Scheduled training date" type="date" :value="$selected?->scheduled_on" required />
                @endif
                @if ($selected)
                    <x-admin.project-field name="status" label="Training status" type="select" required>
                        @foreach ($selected->status === 'completed' ? ['completed'] : ['scheduled', 'completed', 'cancelled'] as $status)
                            <option value="{{ $status }}" @selected(old('status', $selected->status) === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </x-admin.project-field>
                    <x-admin.project-field name="held_on" label="Actual training date (when completed)" type="date" :value="$selected->held_on"
                        :readonly="$selected->status === 'completed'" :max="now('Asia/Manila')->toDateString()" />
                @else
                    <input type="hidden" name="status" value="scheduled">
                @endif
                <x-admin.project-field name="location" label="Location" :value="$selected?->location" maxlength="255" />
                <x-admin.project-field name="is_required" label="Required for project closure" type="select" required>
                    <option value="1" @selected((bool) old('is_required', $selected?->is_required ?? true))>Yes</option>
                    <option value="0" @selected(! old('is_required', $selected?->is_required ?? true))>No</option>
                </x-admin.project-field>
                <button class="workspace-button">{{ $selected ? 'Save training' : 'Schedule training' }}</button>
            </form>
        </section>
    @endif

    <section class="workspace-card admin-record-panel">
        <h2>Training sessions</h2>
        <ul class="admin-record-list">
            @forelse ($selected ? [$selected] : $records as $record)
                <li class="admin-record-row">
                    <div>
                        <strong>{{ $record->title }}</strong>
                        <dl class="admin-record-facts">
                            <div><dt>Scheduled training date</dt><dd>{{ $record->scheduled_on ?? '—' }}</dd></div>
                            <div><dt>Actual training date</dt><dd>{{ $record->held_on ?? '—' }}</dd></div>
                            <div><dt>Status</dt><dd>{{ ucfirst($record->status) }}</dd></div>
                            @if ($record->status === 'completed')<div><dt>Roster attendance</dt><dd>{{ $record->attendee_count }}</dd></div>@endif
                        </dl>
                        @if (! $selected && $project->acceptsMonitoring())
                            <a href="{{ route('field-officer.projects.schedule', ['project' => $project, 'type' => 'trainings', 'activity' => $record->id]) }}">Open {{ $record->title }}</a>
                        @endif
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
