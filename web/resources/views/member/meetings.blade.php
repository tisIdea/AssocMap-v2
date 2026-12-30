@extends('layouts.member')
@section('title', 'Association meetings')
@push('styles') @vite('resources/css/membership-flow.css') @endpush
@section('content')
    <div class="membership-workspace">
    <x-membership-hero :title="$canSchedule ? 'Schedule association meetings' : 'Association meetings'"
        :description="$canSchedule ? 'Schedule meetings and indicate whether they qualify for membership.' : 'Record and finalize attendance after a scheduled meeting begins.'">
        <a class="workspace-button workspace-button-secondary" href="{{ route('member.associations.show', $association) }}">Back to {{ $association->name }}</a>
    </x-membership-hero>
    <x-admin.feedback />
    <div class="grid min-w-0 items-start gap-6 {{ ($canSchedule || $selected) ? 'lg:grid-cols-12' : '' }}">
    <p class="lg:col-span-12"><a class="workspace-button workspace-button-secondary" href="{{ route('member.workspace.schedules') }}">View schedule calendar</a></p>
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
            <h2 id="meeting-heading">{{ $selected->title }}</h2>
            <p class="text-sm text-slate-600">{{ \Illuminate\Support\Carbon::parse($selected->starts_at)->tz('Asia/Manila')->format('M j, Y, g:i A') }} Manila &middot; {{ $state }}</p>
            @if ($state === 'Pending Finalization')
                @php($absent = $applicants->count() - $attendance->count())
                <form data-workflow-form data-attendance method="POST" action="{{ route('member.meetings.attendance', [$association, $selected->id]) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="attendance_snapshot" value="{{ $snapshot }}">
                    @if ($covering)
                        <label>Acting Secretary reason <textarea name="substitution_reason" required maxlength="500" rows="2"></textarea></label>
                    @endif
                    <fieldset class="my-4">
                        <legend class="font-bold">Applicant attendance</legend>
                        <p class="my-2 text-sm">Check each applicant present. Leave absent applicants unchecked. You can correct attendance until you finalize.</p>
                        @forelse ($applicants as $applicant)
                            <label class="flex cursor-pointer items-center gap-3 border-b border-slate-200 py-3">
                                <input class="size-5 shrink-0" type="checkbox" name="application_ids[]" value="{{ $applicant->id }}" @checked($attendance->contains($applicant->id))>
                                <span class="min-w-0">{{ implode(' ', array_filter([$applicant->first_name, $applicant->middle_name, $applicant->last_name, $applicant->suffix])) }}
                                    <small class="block text-slate-600">{{ ucfirst($applicant->status) }}</small>
                                </span>
                            </label>
                        @empty
                            <p>No pending applications predate this meeting.</p>
                        @endforelse
                    </fieldset>
                    <p class="mb-3 font-semibold" role="status" data-attendance-summary>{{ $attendance->count() }} present &middot; {{ $absent }} absent</p>
                    <button class="workspace-button" type="submit">Save Attendance</button>
                </form>
            @elseif ($state === 'Scheduled')
                <p class="mt-4">Attendance opens when the meeting starts.</p>
            @else
                <p class="mt-4">{{ $selected->status === 'finalized' ? 'Attendance is final. Changes require an approved correction request.' : 'This meeting was cancelled.' }}</p>
            @endif
            @if(isset($corrections))
                <h3 class="mt-4 font-semibold">Request an attendance correction</h3>
                <p>The assigned Field Officer must approve each change. {{ $covering ? 'Include why you are covering the Secretary vacancy.' : '' }}</p>
                @forelse($corrections as $row)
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
                @empty
                    <p>No applicants were eligible for this meeting.</p>
                @endforelse
                {{ $corrections->links() }}
            @endif
            @if ($selected->status === 'scheduled')
                <div class="mt-4 flex flex-wrap gap-3 border-t border-slate-200 pt-4">
                    @if ($state === 'Pending Finalization')
                        <form method="POST" action="{{ route('member.meetings.decide', [$association, $selected->id]) }}" data-workflow-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="finalized">
                            <input type="hidden" name="attendance_snapshot" value="{{ $snapshot }}">
                            @if ($covering)
                                <label>Acting Secretary reason <textarea name="substitution_reason" required maxlength="500" rows="2"></textarea></label>
                            @endif
                            <x-membership-confirm label="Finalize Meeting" :heading="'Finalize '.$selected->title.'?'" data-finalize>
                                <strong>{{ $attendance->count() }} present &middot; {{ $absent }} absent</strong>
                                <p>Finalizing locks attendance and may automatically accept eligible applicants. Changes require an approved correction request.</p>
                            </x-membership-confirm>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('member.meetings.decide', [$association, $selected->id]) }}" data-workflow-form>
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="cancelled">
                        @if ($covering)
                            <label>Acting Secretary reason <textarea name="substitution_reason" required maxlength="500" rows="2"></textarea></label>
                        @endif
                        <x-membership-confirm label="Cancel meeting" :heading="'Cancel '.$selected->title.'?'" secondary>
                            This meeting will no longer count for membership. Cancellation cannot be undone.
                        </x-membership-confirm>
                    </form>
                </div>
            @endif
        </section>
    @endif

    <section class="workspace-card admin-record-panel {{ $canSchedule ? ($selected ? 'lg:col-span-12' : 'lg:col-span-7') : ($selected ? 'lg:col-span-5' : '') }}">
        <h2>Scheduled and past meetings</h2>
        <ul class="divide-y divide-slate-200">
            @forelse ($meetings as $meeting)
                <li class="flex flex-wrap items-center justify-between gap-3 py-4">
                    <div class="min-w-0 break-words">
                    <strong class="block break-words">{{ $meeting->title }}</strong>
                    {{ \Illuminate\Support\Carbon::parse($meeting->starts_at)->tz('Asia/Manila')->format('M j, Y, g:i A') }}
                    @if ($meeting->location) &middot; {{ $meeting->location }} @endif
                    <p class="text-sm">{{ $meeting->qualifies_for_membership ? 'Qualifies for membership' : 'Non-qualifying meeting' }}</p>
                    </div>
                    <span class="rounded-full bg-[#ebf2fc] px-3 py-1 text-xs font-semibold text-[#00274e]">{{ \App\Services\AssociationMeetings::statusLabel($meeting->status, $meeting->starts_at) }}</span>
                    @if ($canRecordAttendance && $meeting->status !== 'cancelled')
                        <a class="workspace-button workspace-button-secondary min-w-0 break-words" href="{{ route('member.meetings', ['association' => $association, 'meeting' => $meeting->id]) }}" aria-label="Manage {{ $meeting->title }}">Manage meeting</a>
                    @endif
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
