@extends($role === 'field_officer' ? 'layouts.field-officer' : 'layouts.member')
@section('title', 'Membership applications')
@push('styles') @vite('resources/css/membership-flow.css') @endpush
@section('content')
    <div class="membership-workspace">
    <x-membership-hero title="Membership applications" :eyebrow="$role === 'field_officer' ? 'Field officer queue' : 'President and vice president'"
        :description="$role === 'field_officer' ? 'Review submissions for your assigned association.' : 'Verification and qualifying attendance are tracked separately.'">
        <a href="{{ $role === 'field_officer' ? route('field-officer.index') : route('member.associations.show', $association) }}">Back to workspace</a>
    </x-membership-hero>
    <x-admin.feedback />

    <div class="overflow-hidden rounded-xl border border-[#c3c6d0] bg-white">
    <div class="hidden grid-cols-[1.25fr_1fr_1fr_auto] gap-4 bg-[#edf2fa] px-6 py-4 text-xs font-bold uppercase md:grid" aria-hidden="true">
        <span>Applicant</span><span>Submitted</span><span>Status</span><span>Action</span>
    </div>
    @forelse ($queue['data'] as $application)
        <article class="grid min-w-0 gap-4 border-t border-slate-200 p-6 md:grid-cols-[1.25fr_1fr_1fr_auto] md:items-start">
            <div class="min-w-0 break-words">
                <h2 class="!text-base">{{ $application->first_name }} {{ $application->last_name }}</h2>
                <p class="font-mono text-xs">{{ $application->tracking_number ?? 'Application #'.$application->id }}</p>
            </div>
            <p class="text-sm">{{ $application->submitted_at ? \Illuminate\Support\Carbon::parse($application->submitted_at)->tz('Asia/Manila')->format('M j, Y, g:i A') : 'Submission date unavailable' }}</p>
            <div>
            <span class="inline-flex rounded-full bg-[#ebf2fc] px-3 py-1 text-xs font-bold text-[#00274e]">{{ ucfirst($application->status) }}</span>
            <p class="mt-1 text-sm">{{ min($application->attendance_streak, 3) }} of 3 qualifying meetings</p>
            @if ($application->acceptance_method)<p>Accepted {{ $application->acceptance_method === 'automatic' ? 'automatically' : 'manually' }}</p>@endif
            @if ($application->decline_reason)<p>{{ $application->decline_reason }}</p>@endif
            </div>
            @if ($role === 'field_officer')
                <a class="workspace-button" href="{{ route('membership-applications.review', $application->id) }}">{{ $application->status === 'submitted' ? 'Review and verify' : 'View record' }}</a>
            @elseif ($role === null && in_array($application->status, ['submitted', 'verified'], true))
                <details class="md:col-span-4">
                <summary class="cursor-pointer font-semibold text-[#125db2]">Review decision</summary>
                <form method="POST" action="{{ route('membership-applications.decide', $application->id) }}" class="admin-project-form mt-3">
                    @csrf
                    <x-admin.project-field :id="'decline-'.$application->id" name="decline_reason" label="Reason shown to the applicant when declining" type="select">
                        <option value="">Choose a reason</option>
                        @foreach (\App\Support\MembershipDeclineReason::cases() as $reason)
                            <option value="{{ $reason->value }}" @selected(old('decline_reason') === $reason->value)>{{ $reason->label() }}</option>
                        @endforeach
                    </x-admin.project-field>
                    <div class="flex flex-wrap gap-3">
                        <button class="workspace-button" name="decision" value="declined">Decline application</button>
                        @if ($application->status === 'verified' && $application->attendance_streak >= 3)
                            <button class="workspace-button" name="decision" value="approved">Approve application</button>
                        @endif
                    </div>
                </form>
                </details>
            @endif
        </article>
    @empty
        <p class="p-6">No membership applications recorded.</p>
    @endforelse
    </div>
    @if ($queue['prev_page_url'] || $queue['next_page_url'])
        <nav aria-label="Application pages" class="flex flex-wrap gap-4">
            @if ($queue['prev_page_url'])<a href="{{ $queue['prev_page_url'] }}">Previous applications</a>@endif
            @if ($queue['next_page_url'])<a href="{{ $queue['next_page_url'] }}">Next applications</a>@endif
        </nav>
    @endif
    </div>
@endsection
