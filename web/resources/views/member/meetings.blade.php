@extends('layouts.member')
@section('title', 'Association meetings')
@push('styles') @vite('resources/css/membership-flow.css') @endpush
@section('content')
    <div class="membership-workspace">
    <x-membership-hero :title="$canSchedule ? 'Schedule and manage association meetings' : 'Association meetings'"
        :eyebrow="$canSchedule ? 'President workspace' : 'Secretary workspace'"
        :description="$canSchedule ? 'Schedule meetings and indicate whether they qualify for membership.' : 'Record and finalize attendance after a scheduled meeting begins.'">
        <a href="{{ route('member.associations.show', $association) }}">Back to {{ $association->name }}</a>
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
        <x-admin.project-field name="qualifies_for_membership" label="Counts toward membership" type="select" required>
            <option value="1" @selected(old('qualifies_for_membership', '1') === '1')>Yes</option>
            <option value="0" @selected(old('qualifies_for_membership') === '0')>No</option>
        </x-admin.project-field>
        <button class="workspace-button">Schedule meeting</button>
    </form>
    @endif

    @if ($selected && $selected->status === 'scheduled')
        <section class="workspace-card admin-record-panel lg:order-2 lg:col-span-7">
            <h2>{{ $selected->title }}</h2>
            @if (\Illuminate\Support\Carbon::parse($selected->starts_at)->isFuture())
                <p>Attendance opens when the meeting starts.</p>
            @else
                <form method="POST" action="{{ route('member.meetings.attendance', [$association, $selected->id]) }}">
                    @csrf
                    @method('PUT')
                    <p>Select everyone present, then save attendance before finalizing.</p>
                    <fieldset class="mb-4">
                        <legend>Members present</legend>
                        @forelse ($members as $member)
                            <label class="block"><input type="checkbox" name="membership_ids[]" value="{{ $member->id }}"
                                @checked(in_array((string) $member->id, old('membership_ids', $attendance->pluck('membership_id')->map(fn ($id) => (string) $id)->all()), true))>
                                {{ $member->first_name }} {{ $member->last_name }}</label>
                        @empty
                            <p>No roster members were current on this date.</p>
                        @endforelse
                    </fieldset>
                    <fieldset class="mb-4">
                        <legend>Applicants present</legend>
                        @forelse ($applicants as $applicant)
                            <label class="block"><input type="checkbox" name="application_ids[]" value="{{ $applicant->id }}"
                                @checked(in_array((string) $applicant->id, old('application_ids', $attendance->pluck('application_id')->map(fn ($id) => (string) $id)->all()), true))>
                                {{ $applicant->first_name }} {{ $applicant->last_name }} (#{{ $applicant->id }})</label>
                        @empty
                            <p>No pending applications predate this meeting.</p>
                        @endforelse
                    </fieldset>
                    <button class="workspace-button">Save attendance</button>
                </form>
            @endif
            <form method="POST" action="{{ route('member.meetings.decide', [$association, $selected->id]) }}" class="mt-4 flex flex-wrap gap-3">
                @csrf
                @method('PATCH')
                @unless (\Illuminate\Support\Carbon::parse($selected->starts_at)->isFuture())
                    <button class="workspace-button" name="status" value="finalized">Finalize meeting</button>
                @endunless
                <button class="workspace-button" name="status" value="cancelled">Cancel meeting</button>
            </form>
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
                    <p class="text-sm">{{ $meeting->qualifies_for_membership ? 'Qualifies for membership' : 'Non-qualifying meeting' }}</p>
                    </div>
                    <span class="rounded-full bg-[#ebf2fc] px-3 py-1 text-xs font-semibold text-[#00274e]">{{ ucfirst($meeting->status) }}</span>
                    @if ($canRecordAttendance && $meeting->status === 'scheduled')
                        <a href="{{ route('member.meetings', ['association' => $association, 'meeting' => $meeting->id]) }}">Manage {{ $meeting->title }}</a>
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
