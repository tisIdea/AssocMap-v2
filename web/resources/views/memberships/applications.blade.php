@extends($role === 'field_officer' ? 'layouts.field-officer' : 'layouts.member')
@section('title', 'Membership applications')
@section('content')
    <p><a href="{{ $role === 'field_officer' ? route('field-officer.index') : route('member.associations.show', $association) }}">Back to workspace</a></p>
    <h1>Membership applications</h1>
    <x-admin.feedback />

    @forelse ($queue['data'] as $application)
        <article class="workspace-card admin-record-panel">
            <h2>{{ $application->first_name }} {{ $application->last_name }}</h2>
            <p>{{ ucfirst($application->status) }} &middot; Attendance streak {{ $application->attendance_streak }}</p>
            @if ($application->acceptance_method)<p>Accepted {{ $application->acceptance_method === 'automatic' ? 'automatically' : 'manually' }}</p>@endif
            @if ($application->decline_reason)<p>{{ $application->decline_reason }}</p>@endif
            @if ($role === 'field_officer' && $application->status === 'submitted')
                <p>{{ $application->contact_email }} &middot; {{ $application->contact_number }}</p>
                <form method="POST" action="{{ route('membership-applications.verify', $application->id) }}" class="admin-project-form">
                    @csrf
                    <x-admin.project-field :id="'fishr-'.$application->id" name="fishr_number" label="FishR number" :value="$application->fishr_number" maxlength="100" />
                    <x-admin.project-field :id="'rsbsa-'.$application->id" name="rsbsa_number" label="RSBSA number" :value="$application->rsbsa_number" maxlength="100" />
                    <button class="workspace-button" name="verified" value="1">Confirm verification</button>
                </form>
            @elseif ($role === null && in_array($application->status, ['submitted', 'verified'], true))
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
        <p>No membership applications recorded.</p>
    @endforelse
    @if ($queue['prev_page_url'] || $queue['next_page_url'])
        <nav aria-label="Application pages" class="flex flex-wrap gap-4">
            @if ($queue['prev_page_url'])<a href="{{ $queue['prev_page_url'] }}">Previous applications</a>@endif
            @if ($queue['next_page_url'])<a href="{{ $queue['next_page_url'] }}">Next applications</a>@endif
        </nav>
    @endif
@endsection
