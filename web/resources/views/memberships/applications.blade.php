@extends($role === 'field_officer' ? 'layouts.field-officer' : 'layouts.member')
@section('title', 'Membership applications')
@section('content')
    <h1>Membership applications</h1>
    <x-admin.feedback />

    @forelse ($queue as $application)
        <article class="workspace-card admin-record-panel">
            <h2>{{ $application->full_name }}</h2>
            <p>{{ ucfirst($application->status) }} &middot; Attendance streak {{ $application->attendance_streak }}</p>
            @if ($canDecide || $role === 'field_officer')
                @if ($application->acceptance_method)<p>Accepted {{ $application->acceptance_method === 'automatic' ? 'automatically' : 'manually' }}</p>@endif
                @if ($application->decline_reason)<p>{{ $application->decline_reason }}</p>@endif
            @endif
            @if ($role === 'field_officer' && $application->status === 'submitted')
                <p>{{ $application->contact_email }} &middot; {{ $application->contact_number }}</p>
                <p><a class="workspace-button" href="{{ route('membership-applications.review', $application->id) }}">Review and verify</a></p>
            @elseif ($canDecide && in_array($application->status, ['submitted', 'verified'], true))
                <form method="POST" action="{{ route('membership-applications.decide', $application->id) }}" class="admin-project-form">
                    @csrf
                    <x-admin.project-field :id="'decline-'.$application->id" name="decline_reason" label="Reason for declining" type="textarea" maxlength="2000" />
                    <div class="flex flex-wrap gap-3">
                        <button class="workspace-button" name="decision" value="declined">Decline application</button>
                        @if ($application->status === 'verified' && $application->attendance_streak >= 3)
                            <button class="workspace-button" name="decision" value="approved">Approve application</button>
                        @endif
                    </div>
                </form>
            @endif
        </article>
    @empty
        <p class="workspace-card admin-record-panel">No applications to display.</p>
    @endforelse
    @if ($queue->previousPageUrl() || $queue->nextPageUrl())
        <nav aria-label="Application pages" class="flex flex-wrap gap-4">
            @if ($queue->previousPageUrl())<a href="{{ $queue->previousPageUrl() }}">Previous applications</a>@endif
            @if ($queue->nextPageUrl())<a href="{{ $queue->nextPageUrl() }}">Next applications</a>@endif
        </nav>
    @endif
@endsection
