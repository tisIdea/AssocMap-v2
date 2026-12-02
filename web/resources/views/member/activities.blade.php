@extends('layouts.member')
@section('title', 'Association Activities')
@section('content')
    <p><a href="{{ route('member.associations.show', $membership->association_id) }}">Back to {{ $membership->association->name }}</a></p>
    <h1>Association Activities</h1>
    <nav aria-label="Activity status" class="flex flex-wrap gap-4">
        <a href="{{ route('member.activities', $membership->association_id) }}" @if ($tab === 'upcoming') aria-current="page" class="font-bold" @endif>Upcoming</a>
        <a href="{{ route('member.activities', ['association' => $membership->association_id, 'tab' => 'completed']) }}"
           @if ($tab === 'completed') aria-current="page" class="font-bold" @endif>Completed</a>
    </nav>

    <ul class="grid list-none gap-3 p-0">
        @forelse ($activities as $activity)
            <li class="workspace-card admin-record-panel min-w-0 break-words">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0 wrap-anywhere">
                        <h2>{{ $activity->title }}</h2>
                        <p>{{ $activity->activity_type }} &middot; {{ $activity->display_date }}</p>
                        @if ($activity->location)<p>{{ $activity->location }}</p>@endif
                    </div>
                    <x-admin.status :active="$activity->status_label === 'Completed'">{{ $activity->status_label }}</x-admin.status>
                </div>
            </li>
        @empty
            <li>{{ $tab === 'completed' ? 'No completed or cancelled activities yet.' : 'No scheduled activities or activities awaiting completion.' }}</li>
        @endforelse
    </ul>
    @if ($activities->hasPages())
        <nav aria-label="Activity pages" class="flex flex-wrap gap-4">
            @if ($activities->previousPageUrl())<a href="{{ $activities->previousPageUrl() }}">Previous activities</a>@endif
            @if ($activities->nextPageUrl())<a href="{{ $activities->nextPageUrl() }}">Next activities</a>@endif
        </nav>
    @endif
@endsection
