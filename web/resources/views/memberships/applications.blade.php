@extends($role === 'field_officer' ? 'layouts.field-officer' : 'layouts.member')
@section('title', 'Membership applications')
@push('styles') @vite('resources/css/membership-flow.css') @endpush
@section('content')
    <div class="membership-workspace">
    <x-membership-hero :title="$role === 'field_officer' || $canDecide ? 'Membership applications' : 'Applicants'" />
    <x-admin.feedback />

    <div class="overflow-hidden rounded-xl border border-[#c3c6d0] bg-white">
    <div class="hidden grid-cols-[1.25fr_1fr_1fr_auto] gap-4 bg-[#edf2fa] px-6 py-4 text-xs font-bold uppercase md:grid" aria-hidden="true">
        <span>Applicant</span><span>Submitted</span><span>Status</span><span>Action</span>
    </div>
    @forelse ($queue as $application)
        <article class="grid min-w-0 gap-4 border-t border-slate-200 p-6 md:grid-cols-[1.25fr_1fr_1fr_auto] md:items-start">
            <div class="min-w-0 break-words">
                <h2 class="!text-base">{{ $application->full_name }}</h2>
                @if ($application->tracking_number ?? null)<p class="font-mono text-xs">{{ $application->tracking_number }}</p>@endif
            </div>
            <p class="text-sm">{{ $application->submitted_at ? \Illuminate\Support\Carbon::parse($application->submitted_at)->tz('Asia/Manila')->format('M j, Y, g:i A') : 'Submission date unavailable' }}</p>
            <div>
            <span class="inline-flex rounded-full bg-[#ebf2fc] px-3 py-1 text-xs font-bold text-[#00274e]">{{ ucfirst($application->status) }}</span>
            <p class="mt-1 text-sm">{{ min($application->attendance_streak, 3) }} of 3 qualifying meetings</p>
            @if (($application->acceptance_method ?? null) && ($canDecide || $role === 'field_officer'))<p>Accepted {{ $application->acceptance_method === 'automatic' ? 'automatically' : 'manually' }}</p>@endif
            @if (($application->decline_reason ?? null) && ($canDecide || $role === 'field_officer'))<p>{{ $application->decline_reason }}</p>@endif
            </div>
            @if ($role === 'field_officer')
                <a class="workspace-button" href="{{ route('membership-applications.review', $application->id) }}">{{ $application->status === 'submitted' ? 'Review and verify' : 'View record' }}</a>
            @elseif ($canDecide && in_array($application->status, ['submitted', 'verified'], true))
                <details class="md:col-span-4">
                <summary class="cursor-pointer font-semibold text-[#125db2]">Review decision</summary>
                <form method="POST" action="{{ route('membership-applications.decide', $application->id) }}" class="admin-project-form mt-3">
                    @csrf
                    <x-admin.project-field :id="'decline-'.$application->id" name="decline_reason" label="Reason for declining" type="textarea" maxlength="2000" />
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
    @if ($queue->previousPageUrl() || $queue->nextPageUrl())
        <nav aria-label="Application pages" class="flex flex-wrap gap-4">
            @if ($queue->previousPageUrl())<a href="{{ $queue->previousPageUrl() }}">Previous applications</a>@endif
            @if ($queue->nextPageUrl())<a href="{{ $queue->nextPageUrl() }}">Next applications</a>@endif
        </nav>
    @endif
    </div>
@endsection
