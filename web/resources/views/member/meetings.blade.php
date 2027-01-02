@extends($isAdmin ? 'layouts.admin' : 'layouts.member')
@section('title', 'Association meetings')
@push('styles') @vite('resources/css/membership-flow.css') @endpush
@section('content')
    <div class="membership-workspace">
    <x-membership-hero :title="$canSchedule ? 'Schedule and manage association meetings' : 'Association meetings'"
        :eyebrow="$isAdmin ? 'System Administrator workspace' : ($canSchedule ? 'President workspace' : ($canRecordAttendance ? 'Secretary workspace' : 'Vice President workspace'))"
        :description="$isAdmin ? 'Review meeting schedules and recorded attendance.' : ($canSchedule ? 'Schedule meetings and review attendance.' : 'Review and record attendance after a meeting begins.')">
        <a href="{{ route($isAdmin ? 'admin.associations.show' : 'member.associations.show', $association) }}">Back to {{ $association->name }}</a>
    </x-membership-hero>
    <x-admin.feedback />
    <div class="grid items-start gap-6 {{ ($canSchedule || $selected) ? 'lg:grid-cols-12' : '' }}">
    @if ($canSchedule)
    <form method="POST" action="{{ route('member.meetings.schedule', $association) }}" class="workspace-card admin-record-panel admin-project-form lg:col-span-5">
        @csrf
        <h2>Schedule a meeting</h2>
        <x-admin.project-field name="title" label="Meeting title" maxlength="150" required />
        <x-admin.project-field name="starts_at" label="Start time (Manila)" type="datetime-local" required />
        <x-admin.project-field name="location" label="Location" maxlength="255" />
        <x-admin.project-field name="qualifies_for_membership" label="Meeting purpose" type="select" required>
            <option value="1" @selected(old('qualifies_for_membership', '1') === '1')>Membership application meeting</option>
            <option value="0" @selected(old('qualifies_for_membership') === '0')>Other association meeting</option>
        </x-admin.project-field>
        <button class="workspace-button">Schedule meeting</button>
    </form>
    @endif

    @if ($selected)
        <section class="workspace-card admin-record-panel lg:order-2 lg:col-span-7">
            <h2>{{ $selected->title }}</h2>
            @if ($finalizedBy)
                <p class="text-sm">Finalized by {{ $finalizedBy->first_name }} {{ $finalizedBy->last_name }}</p>
            @endif
            @if (($selected->finalization_substitution_reason ?? null))
                <p class="text-sm">Finalization substitution reason: {{ $selected->finalization_substitution_reason }}</p>
            @endif
            @if ($attendanceLocked)
                <p>Attendance recorded and locked.</p>
                @if ($submittedBy)
                    <p class="text-sm">Submitted by {{ $submittedBy->first_name }} {{ $submittedBy->last_name }}</p>
                @endif
                @if (($selected->attendance_substitution_reason ?? null))
                    <p class="text-sm">Substitution reason: {{ $selected->attendance_substitution_reason }}</p>
                @endif
                @if (($selected->late_attendance_reason ?? null))
                    <p class="text-sm">Late submission reason: {{ $selected->late_attendance_reason }}</p>
                @endif
                <ul class="mt-3 divide-y divide-slate-200">
                    @forelse ($attendance as $entry)
                        @php
                            $person = $entry->membership_id
                                ? $members->firstWhere('id', $entry->membership_id)
                                : $applicants->firstWhere('id', $entry->application_id);
                        @endphp
                        <li class="flex justify-between gap-3 py-2 text-sm">
                            <span>{{ $person?->first_name }} {{ $person?->last_name }}
                                ({{ $entry->membership_id ? 'Member' : 'Applicant' }})
                            </span>
                            <strong>{{ $entry->present ? 'Present' : 'Absent' }}</strong>
                        </li>
                    @empty
                        <li>No eligible attendees were listed.</li>
                    @endforelse
                </ul>
            @elseif (! $selected->qualifies_for_membership)
                <p>Attendance is recorded only for membership application meetings.</p>
            @elseif ($selected->status === 'cancelled')
                <p>Attendance is unavailable for a cancelled meeting.</p>
            @elseif (!$meetingStarted)
                <p>Attendance opens when the meeting starts.</p>
            @elseif ($selected->status === 'scheduled' && $canRecordAttendance)
                <div data-qr-secretary
                    data-open-url="{{ route('member.meetings.qr.open', [$association, $selected->id]) }}"
                    data-scan-url="{{ route('member.meetings.qr.scan', [$association, $selected->id]) }}"
                    data-confirm-url="{{ route('member.meetings.qr.confirm', [$association, $selected->id]) }}"
                    data-summary-url="{{ route('member.meetings.qr.summary', [$association, $selected->id]) }}"
                    data-session-open="{{ $qrSession ? '1' : '0' }}"
                    class="space-y-3">
                    @csrf
                    @unless ($qrSession)
                        <button type="button" data-open class="workspace-button">Open attendance</button>
                    @else
                        <button type="button" data-scan class="workspace-button">Scan applicant QR</button>
                        <video data-video autoplay muted playsinline hidden class="w-full max-w-sm rounded-lg"></video>
                        <div data-preview hidden class="space-y-2">
                            <p data-name class="font-semibold"></p>
                            <p>Verify the applicant in person before confirming.</p>
                            <button type="button" data-confirm class="workspace-button">Confirm attendance</button>
                            <button type="button" data-cancel class="workspace-button workspace-button-secondary">Cancel</button>
                        </div>
                        <button type="button" data-summary class="workspace-button">Close attendance</button>
                        <div data-review hidden class="space-y-2">
                            <p data-counts class="font-semibold"></p>
                            <ul data-applicants class="divide-y divide-slate-200"></ul>
                            <button type="button" data-close class="workspace-button">Confirm closure</button>
                        </div>
                    @endunless
                    <p data-status role="status" aria-live="polite" class="text-sm"></p>
                </div>
                @vite('resources/js/qr-secretary.js')
            @else
                <p>Attendance not recorded.</p>
            @endif
            @if ($selected->status === 'scheduled' && $canRecordAttendance)
                @if ($canSubstitute)
                    <details class="mt-4">
                        <summary class="cursor-pointer font-semibold">Finalize as substitute</summary>
                @endif
                <form method="POST" action="{{ route('member.meetings.decide', [$association, $selected->id]) }}" class="mt-4 flex flex-wrap gap-3">
                    @csrf
                    @method('PATCH')
                    @if ($meetingStarted && (! $selected->qualifies_for_membership || $attendanceLocked))
                        @if ($canSubstitute)
                            <x-admin.project-field id="finalization-reason" name="substitution_reason" label="Finalization substitution reason" type="textarea" maxlength="1000" required />
                        @endif
                        <button class="workspace-button" name="status" value="finalized">Finalize meeting</button>
                    @endif
                    @if ($canRecordAttendance)
                        <button class="workspace-button" name="status" value="cancelled">Cancel meeting</button>
                    @endif
                </form>
                @if ($canSubstitute)
                    </details>
                @endif
            @endif
        </section>
    @endif

    <section class="workspace-card admin-record-panel {{ $canSchedule ? ($selected ? 'lg:col-span-12' : 'lg:col-span-7') : ($selected ? 'lg:col-span-5' : '') }}">
        <h2>Scheduled and past meetings</h2>
        <ul class="divide-y divide-slate-200">
            @forelse ($meetings as $meeting)
                <li class="flex flex-wrap items-center justify-between gap-3 py-4">
                    <div>
                    <strong class="block">{{ $meeting->title }}</strong>
                    {{ \Illuminate\Support\Carbon::parse($meeting->starts_at)->tz('Asia/Manila')->format('M j, Y, g:i A') }}
                    @if ($meeting->location) &middot; {{ $meeting->location }} @endif
                    <p class="text-sm">{{ $meeting->qualifies_for_membership ? 'Membership application meeting' : 'Other association meeting' }}</p>
                    </div>
                    <span class="rounded-full bg-[#ebf2fc] px-3 py-1 text-xs font-semibold text-[#00274e]">{{ ucfirst($meeting->status) }}</span>
                    <a href="{{ route('member.meetings', ['association' => $association, 'meeting' => $meeting->id]) }}">{{ $canRecordAttendance ? 'Manage' : 'View' }} {{ $meeting->title }}</a>
                </li>
            @empty
                <li>No meetings recorded.</li>
            @endforelse
        </ul>
        <x-admin.record-pagination :records="$meetings" label="Meeting pages" />
    </section>
    </div>
    </div>
@endsection
