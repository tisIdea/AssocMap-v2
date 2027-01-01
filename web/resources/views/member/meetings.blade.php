@extends('layouts.member')
@section('title', 'Association meetings')
@push('styles') @vite('resources/css/membership-flow.css') @endpush
@section('content')
    <div class="membership-workspace">
    <x-membership-hero :title="$canSchedule ? 'Schedule association meetings' : 'Association meetings'"
        :description="$canSchedule ? 'Schedule meetings and indicate whether they qualify for membership.' : 'After a meeting starts, record attendance only if there are eligible applicants.'">
        <a class="workspace-button workspace-button-secondary" href="{{ route('member.associations.show', $association) }}">Back to {{ $association->name }}</a>
    </x-membership-hero>
    <x-admin.feedback />
    <div class="grid min-w-0 items-start gap-6 {{ ($canSchedule || $selected) ? 'lg:grid-cols-12' : '' }}">
    @if ($canSchedule)
    <form data-workflow-form method="POST" action="{{ route('member.meetings.schedule', $association) }}" class="workspace-card admin-record-panel admin-project-form lg:col-span-5">
        @csrf
        <h2>Schedule a meeting</h2>
        <x-admin.project-field name="title" label="Meeting title" maxlength="150" required />
        <x-admin.project-field name="starts_at" label="Start time (Manila)" type="datetime-local" required />
        <x-admin.project-field name="location" label="Location" maxlength="255" />
        <x-admin.project-field name="qualifies_for_membership" label="Counts toward membership" type="select" required>
            <option value="1" @selected(old('qualifies_for_membership', '1') === '1')>Yes</option>
            <option value="0" @selected(old('qualifies_for_membership') === '0')>No</option>
        </x-admin.project-field>
        <button class="workspace-button">Schedule meeting</button>
    </form>
    @endif

    @if ($selected)
        @php($state = \App\Services\AssociationMeetings::statusLabel($selected->status, $selected->starts_at))
        <section class="workspace-card admin-record-panel min-w-0 break-words lg:order-2 lg:col-span-7" aria-labelledby="meeting-heading">
            <header class="admin-record-panel-heading">
                <div class="min-w-0">
                    <h2 id="meeting-heading">{{ $selected->title }}</h2>
                    <p>{{ \Illuminate\Support\Carbon::parse($selected->starts_at, 'UTC')->tz('Asia/Manila')->format('M j, Y, g:i A') }} Manila
                        @if ($selected->location) &middot; {{ $selected->location }} @endif
                    </p>
                </div>
                <x-admin.status :active="$selected->status === 'finalized'">{{ $state }}</x-admin.status>
            </header>
            @if ($state === 'Pending Finalization' && $applicants->isEmpty())
                <p class="admin-record-empty">No applicants are eligible for this meeting. You can finalize it without recording attendance.</p>
            @elseif ($state === 'Pending Finalization')
                @php($absent = $applicants->count() - $attendance->count())
                <form data-workflow-form data-attendance method="POST" action="{{ route('member.meetings.attendance', [$association, $selected->id]) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="attendance_snapshot" value="{{ $snapshot }}">
                    @if ($covering)
                        <x-admin.project-field name="substitution_reason" id="attendance-reason" type="textarea" label="Acting Secretary reason" required maxlength="500" rows="2" />
                    @endif
                    <fieldset>
                        <legend class="font-bold">Applicant attendance</legend>
                        <p class="admin-record-note">Check each applicant who attended. Leave absent applicants unchecked.</p>
                        @foreach ($applicants as $applicant)
                            <label>
                                <input type="checkbox" name="application_ids[]" value="{{ $applicant->id }}" @checked($attendance->contains($applicant->id))>
                                <span class="min-w-0">{{ implode(' ', array_filter([$applicant->first_name, $applicant->middle_name, $applicant->last_name, $applicant->suffix])) }}
                                    <small class="block text-slate-600">{{ ucfirst($applicant->status) }}</small>
                                </span>
                            </label>
                        @endforeach
                    </fieldset>
                    <p class="mb-3 font-semibold" role="status" data-attendance-summary>{{ $attendance->count() }} present &middot; {{ $absent }} absent</p>
                    <button class="workspace-button" type="submit">Save Attendance</button>
                </form>
            @elseif ($state === 'Scheduled')
                <p class="admin-record-note">Eligible applicants will appear here when the meeting starts.</p>
            @elseif (isset($corrections) && $corrections->total() === 0)
                <p class="admin-record-empty">No applicants were eligible for this meeting.</p>
            @else
                <p class="mt-4">{{ $selected->status === 'finalized' ? 'Attendance is final. Changes require an approved correction request.' : 'This meeting was cancelled.' }}</p>
            @endif
            @if (isset($corrections) && $corrections->total() > 0)
                <h3 class="mt-4 font-semibold">Request an attendance correction</h3>
                <p>The assigned Field Officer must approve each change. {{ $covering ? 'Include why you are covering the Secretary vacancy.' : '' }}</p>
                @foreach ($corrections as $row)
                    <details class="mt-3 border-t pt-3">
                        <summary class="cursor-pointer">{{ $row->first_name }} {{ $row->middle_name }} {{ $row->last_name }} {{ $row->suffix }} · {{ $row->present?'Present':'Absent' }}</summary>
                        <form class="admin-project-form" method="post" action="{{ route('member.meetings.correction',[$association,$selected->id]) }}">
                            @csrf
                            <input type="hidden" name="application_id" value="{{ $row->id }}">
                            <input type="hidden" name="latest" value="{{ $row->latest }}">
                            <input type="hidden" name="present" value="{{ $row->present?0:1 }}">
                            <label>Reason<textarea name="reason" class="block w-full rounded-lg border p-2" maxlength="500" required></textarea></label>
                            <button class="workspace-button">Request change to {{ $row->present?'absent':'present' }}</button>
                        </form>
                    </details>
                @endforeach
                <x-admin.record-pagination :records="$corrections" label="Applicant pages" />
            @endif
            @if ($selected->status === 'scheduled')
                <div class="admin-record-actions admin-record-panel-actions border-t border-slate-200 pt-4">
                    @if ($state === 'Pending Finalization')
                        <form method="POST" action="{{ route('member.meetings.decide', [$association, $selected->id]) }}" data-workflow-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="finalized">
                            <input type="hidden" name="attendance_snapshot" value="{{ $snapshot }}">
                            @if ($covering)
                                <x-admin.project-field name="substitution_reason" id="finalize-reason" type="textarea" label="Acting Secretary reason" required maxlength="500" rows="2" />
                            @endif
                            <x-membership-confirm label="Finalize Meeting" :heading="'Finalize '.$selected->title.'?'" data-finalize>
                                @if ($applicants->isEmpty())
                                    <p>No applicants are eligible. This will finalize the meeting without recording attendance.</p>
                                @else
                                    <strong>{{ $attendance->count() }} present &middot; {{ $absent }} absent</strong>
                                    <p>Finalizing locks attendance and may automatically accept eligible applicants. Changes require an approved correction request.</p>
                                @endif
                            </x-membership-confirm>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('member.meetings.decide', [$association, $selected->id]) }}" data-workflow-form>
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="cancelled">
                        @if ($covering)
                            <x-admin.project-field name="substitution_reason" id="cancel-reason" type="textarea" label="Acting Secretary reason" required maxlength="500" rows="2" />
                        @endif
                        <x-membership-confirm label="Cancel meeting" :heading="'Cancel '.$selected->title.'?'" secondary>
                            This meeting will no longer count for membership. Cancellation cannot be undone.
                        </x-membership-confirm>
                    </form>
                </div>
            @endif
        </section>
    @endif

    <section class="workspace-card admin-record-panel min-w-0 {{ $canSchedule ? ($selected ? 'lg:col-span-12' : 'lg:col-span-7') : ($selected ? 'lg:col-span-5' : '') }}">
        <header class="admin-record-panel-heading">
            <h2>Scheduled and past meetings</h2>
            <a class="workspace-button workspace-button-secondary" href="{{ route('member.workspace.schedules') }}">View schedule calendar</a>
        </header>
        <ul class="admin-record-list divide-y divide-slate-200">
            @forelse ($meetings as $meeting)
                @php($meetingState = \App\Services\AssociationMeetings::statusLabel($meeting->status, $meeting->starts_at))
                <li class="flex flex-wrap items-center justify-between gap-3 py-4">
                    <div class="min-w-0 break-words">
                    <strong class="block break-words">{{ $meeting->title }}</strong>
                    {{ \Illuminate\Support\Carbon::parse($meeting->starts_at, 'UTC')->tz('Asia/Manila')->format('M j, Y, g:i A') }}
                    @if ($meeting->location) &middot; {{ $meeting->location }} @endif
                    <p class="admin-record-note">{{ $meeting->qualifies_for_membership ? 'Qualifies for membership' : 'Non-qualifying meeting' }}</p>
                    @if ($canRecordAttendance && $meetingState === 'Pending Finalization' && ! $meeting->has_applicants)
                        <p class="admin-record-note">No attendance required</p>
                    @endif
                    </div>
                    <x-admin.status :active="$meeting->status === 'finalized'">{{ $meetingState }}</x-admin.status>
                    @if ($canRecordAttendance && $meeting->status !== 'cancelled')
                        <a class="workspace-button workspace-button-secondary min-w-0 break-words" href="{{ route('member.meetings', ['association' => $association, 'meeting' => $meeting->id]) }}" aria-label="Manage {{ $meeting->title }}">Manage meeting</a>
                    @endif
                </li>
            @empty
                <li class="admin-record-empty">No meetings recorded.</li>
            @endforelse
        </ul>
        <x-admin.record-pagination :records="$meetings" label="Meeting pages" />
    </section>
    </div>
    </div>
@endsection
