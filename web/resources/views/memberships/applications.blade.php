@extends($role === 'field_officer' ? 'layouts.field-officer' : 'layouts.member')
@section('title', 'Membership applications')
@push('styles') @vite('resources/css/membership-flow.css') @endpush
@section('content')
    <div class="membership-workspace">
    <x-membership-hero :title="! $attendanceOnly ? 'Membership applications' : 'Applicants'" />
    <x-admin.feedback />
    @if ($attendanceOnly)
        <a class="workspace-button" href="{{ route('member.meetings', request()->route('association')) }}">Manage meeting attendance</a>
    @endif
    @if ($role === 'field_officer')
        <x-admin.record-filters :action="route('field-officer.workspace.member-applications')" :search="$filters['q'] ?? ''" label="Applicant or association" :filtered="isset($filters['association']) || isset($filters['status'])">
            <div class="admin-field">
                <label for="association">Association</label>
                <select id="association" name="association">
                    <option value="">All assigned associations</option>
                    @foreach ($associations as $id => $name)
                        <option value="{{ $id }}" @selected(($filters['association'] ?? '') === $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="admin-field">
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="">All statuses</option>
                    @foreach (['submitted', 'verified', 'approved', 'declined','returned','withdrawn'] as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
        </x-admin.record-filters>
    @endif

    <div @if ($role === 'field_officer') data-officer-applications @endif class="overflow-hidden rounded-xl border border-[#c3c6d0] bg-white">
    <div class="hidden grid-cols-[1.25fr_1fr_1fr_auto] gap-4 bg-[#edf2fa] px-6 py-4 text-xs font-bold uppercase md:grid" aria-hidden="true">
        <span>Applicant</span><span>Submitted</span><span>Status</span><span>Action</span>
    </div>
    @forelse ($queue as $application)
        <article class="grid min-w-0 gap-4 border-t border-slate-200 p-6 md:grid-cols-[1.25fr_1fr_1fr_auto] md:items-start">
            <div class="min-w-0 break-words">
                <h2 class="!text-base">{{ $application->full_name }}</h2>
                @if ($role === 'field_officer')
                    <p class="mt-1 text-sm">Application reference: <strong>{{ $application->tracking_number ?? 'Not recorded' }}</strong></p>
                    <p class="mt-2 text-sm font-semibold">{{ $application->association_name }}</p>
                    <p class="text-sm text-slate-600">{{ isset($application->residence) ? 'Residence: '.$application->residence : 'Association location: '.$application->barangay.', '.$application->municipality }}</p>
                @elseif ($application->tracking_number ?? null)
                    <p class="font-mono text-xs">{{ $application->tracking_number }}</p>
                @endif
            </div>
            <p class="text-sm">{{ $application->submitted_at ? \Illuminate\Support\Carbon::parse($application->submitted_at)->tz('Asia/Manila')->format('M j, Y, g:i A') : 'Submission date unavailable' }}</p>
            <div>
            <span class="inline-flex rounded-full bg-[#ebf2fc] px-3 py-1 text-xs font-bold text-[#00274e]">{{ ucfirst($application->status) }}</span>
            <p class="mt-1 text-sm">{{ isset($application->attendance_streak) ? min($application->attendance_streak, 3).' of 3 qualifying meetings' : 'Attendance unavailable' }}</p>
            @if ($application->attendance_pending && in_array($application->status, ['submitted', 'verified','returned'], true))
                <p class="mt-1 text-sm font-semibold text-amber-900">Pending Finalization</p>
            @endif
            @if (($application->acceptance_method ?? null))<p>Accepted {{ $application->acceptance_method === 'automatic' ? 'automatically' : 'manually' }}</p>@endif
            @if (($application->decline_reason ?? null) && $role === 'field_officer')<p>{{ $application->decline_reason }}</p>@endif
            </div>
            @if ($role === 'field_officer')
                <a class="workspace-button" href="{{ route('membership-applications.review', $application->id) }}">{{ $application->status === 'submitted' ? 'Review and verify' : 'View record' }}</a>
            @endif
        </article>
    @empty
        <p class="p-6">{{ $role === 'field_officer' ? 'No applications match your current assignments and filters.' : 'No membership applications recorded.' }}</p>
    @endforelse
    </div>
    @if ($role === 'field_officer')
        <x-admin.record-pagination :records="$queue" label="Application pages" />
    @elseif ($queue->previousPageUrl() || $queue->nextPageUrl())
        <nav aria-label="Application pages" class="flex flex-wrap gap-4">
            @if ($queue->previousPageUrl())<a href="{{ $queue->previousPageUrl() }}">Previous applications</a>@endif
            @if ($queue->nextPageUrl())<a href="{{ $queue->nextPageUrl() }}">Next applications</a>@endif
        </nav>
    @endif
    </div>
@endsection
