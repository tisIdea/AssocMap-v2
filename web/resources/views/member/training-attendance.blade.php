@extends('layouts.member')
@section('title', 'Training attendance')
@section('content')
    <p><a class="workspace-button workspace-button-secondary" href="{{ route('member.associations.show', $project->association_id) }}">Back to association</a></p>
    <h1>Training attendance</h1>
    <p>{{ $project->project_name }}</p>
    <x-admin.feedback />

    @if ($training && $project->acceptsMonitoring())
        <form method="POST" action="{{ route('member.training-attendance.store', [$project, $training->id]) }}" class="workspace-card admin-record-panel">
            @csrf
            @method('PUT')
            <h2>{{ $training->title }}</h2>
            <fieldset>
                <legend>Add members who attended</legend>
                @forelse ($members as $member)
                    <label class="block"><input type="checkbox" name="membership_ids[]" value="{{ $member->id }}" @checked($present->contains($member->id)) @disabled($present->contains($member->id))>
                        {{ $member->first_name }} {{ $member->last_name }}</label>
                @empty
                    <p>No members were current on the training date.</p>
                @endforelse
            </fieldset>
            <p>Training attendance is recorded separately from meeting attendance.</p>
            <button class="workspace-button">Save attendance</button>
        </form>
    @endif
    <section class="workspace-card admin-record-panel">
        <h2>Completed trainings</h2>
        <ul class="admin-record-list">
            @forelse ($trainings as $record)
                <li class="workspace-linked-record py-3">{{ $record->held_on }} &middot; <a href="{{ route('member.training-attendance', ['project' => $project, 'training' => $record->id]) }}">{{ $record->title }}</a></li>
            @empty
                <li>No completed trainings yet.</li>
            @endforelse
        </ul>
        <x-admin.record-pagination :records="$trainings" label="Training pages" />
    </section>
@endsection
