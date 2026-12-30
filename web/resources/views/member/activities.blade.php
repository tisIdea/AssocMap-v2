@extends('layouts.member')
@section('title', 'Association Activities')
@section('content')
    <p><a class="workspace-button workspace-button-secondary" href="{{ route('member.associations.show', $membership->association_id) }}">Back to {{ $membership->association->name }}</a></p>
    <h1>Association Activities</h1>
    <nav aria-label="Activity status" class="workspace-card workspace-tabs">
        <a href="{{ route('member.activities', $membership->association_id) }}" @if ($tab === 'upcoming') aria-current="page" @endif>Upcoming</a>
        <a href="{{ route('member.activities', ['association' => $membership->association_id, 'tab' => 'completed']) }}"
           @if ($tab === 'completed') aria-current="page" @endif>History</a>
    </nav>

    @if ($activities->isNotEmpty())
    <ul class="grid list-none gap-3 p-0">
        @foreach ($activities as $activity)
            <li @class(['workspace-card admin-record-panel min-w-0 break-words', 'workspace-linked-record' => $activity->activity_type === 'Training'])>
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0 wrap-anywhere">
                        @if ($activity->activity_type === 'Training')
                            <h2><a href="{{ route('member.workspace.schedules', ['training' => $activity->id, 'date' => $activity->activity_date, 'type' => 'trainings']) }}">{{ $activity->title }}</a></h2>
                        @else
                            <h2>{{ $activity->title }}</h2>
                        @endif
                        <p>{{ $activity->activity_type }} &middot; {{ $activity->display_date }}</p>
                        @if ($activity->location)<p>{{ $activity->location }}</p>@endif
                    </div>
                    <x-admin.status :active="$activity->status_label === 'Completed'">{{ $activity->status_label }}</x-admin.status>
                </div>
            </li>
        @endforeach
    </ul>
    @endif
    @if ($activities->hasPages())
        <nav aria-label="Activity pages" class="flex flex-wrap gap-4">
            @if ($activities->previousPageUrl())<a class="workspace-button workspace-button-secondary" href="{{ $activities->previousPageUrl() }}">Previous activities</a>@endif
            @if ($activities->nextPageUrl())<a class="workspace-button workspace-button-secondary" href="{{ $activities->nextPageUrl() }}">Next activities</a>@endif
        </nav>
    @endif
@endsection
