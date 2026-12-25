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
            @if ($selected->finalization_substitution_reason)
                <p class="text-sm">Finalization substitution reason: {{ $selected->finalization_substitution_reason }}</p>
            @endif
            @if ($attendanceLocked)
                <p>Attendance recorded and locked.</p>
                @if ($submittedBy)
                    <p class="text-sm">Submitted by {{ $submittedBy->first_name }} {{ $submittedBy->last_name }}</p>
                @endif
                @if ($selected->attendance_substitution_reason)
                    <p class="text-sm">Substitution reason: {{ $selected->attendance_substitution_reason }}</p>
                @endif
                @if ($selected->late_attendance_reason)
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
            @elseif (($selected->status === 'scheduled' || $attendanceLate) && ($canRecordAttendance || $canSubstitute))
                <p>Attendance not recorded.</p>
                @if ($canSubstitute)
                    <details>
                        <summary class="cursor-pointer font-semibold">Record as substitute</summary>
                        <p class="text-sm">Use this action only when the Secretary is unavailable.</p>
                @endif
                <form method="POST" action="{{ route('member.meetings.attendance', [$association, $selected->id]) }}">
                    @csrf
                    @method('PUT')
                    <p class="mb-3 text-sm">Mark each person Present or Absent. Submitting locks the list.</p>
                    @foreach (['members' => $members, 'applicants' => $applicants] as $group => $people)
                        <h3 class="mb-2">{{ ucfirst($group) }}</h3>
                        @forelse ($people as $person)
                            <fieldset class="mb-2 border-b border-slate-200 pb-2">
                                <legend class="text-sm font-semibold">{{ $person->first_name }} {{ $person->last_name }} (#{{ $person->id }})</legend>
                                <div class="flex flex-wrap gap-4">
                                    @foreach (['present' => 'Present', 'absent' => 'Absent'] as $value => $label)
                                        <label class="inline-flex min-h-9 items-center gap-2 text-sm">
                                            <input type="radio" name="{{ $group }}[{{ $person->id }}]" value="{{ $value }}"
                                                @checked(old($group.'.'.$person->id) === $value) required>
                                            {{ $label }}
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @empty
                            <p class="mb-3 text-sm">No eligible {{ $group }}.</p>
                        @endforelse
                    @endforeach
                    @if ($attendanceLate)
                        <x-admin.project-field name="late_reason" label="Reason for late submission" type="textarea" maxlength="1000" required />
                    @endif
                    @if ($canSubstitute)
                        <x-admin.project-field name="substitution_reason" label="Reason the Secretary is unavailable" type="textarea" maxlength="1000" required />
                    @endif
                    <button class="workspace-button">{{ $attendanceLate ? 'Submit late attendance' : 'Submit attendance' }}</button>
                </form>
                @if ($canSubstitute)
                    </details>
                @endif
            @else
                <p>Attendance not recorded.</p>
            @endif
            @if ($selected->status === 'scheduled' && ($canRecordAttendance || ($canSubstitute && $meetingStarted && !$secretaryRecordedPresent)))
                @if ($canSubstitute)
                    <details class="mt-4">
                        <summary class="cursor-pointer font-semibold">Finalize as substitute</summary>
                @endif
                <form method="POST" action="{{ route('member.meetings.decide', [$association, $selected->id]) }}" class="mt-4 flex flex-wrap gap-3">
                    @csrf
                    @method('PATCH')
                    @if ($meetingStarted)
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
