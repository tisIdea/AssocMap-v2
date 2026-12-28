@extends('layouts.admin')
@section('title', 'Application details')
@section('content')
    @php
        $date = fn ($value) => \Illuminate\Support\Carbon::parse($value)->tz('Asia/Manila')->format('M j, Y, g:i A');
    @endphp
    <x-admin.page-header title="Application details" :back="route('admin.workspace.member-applications', $filters)" back-label="Back to applications">
        <span class="admin-record-note">View only</span>
    </x-admin.page-header>
    <div class="membership-monitor">
        <section class="workspace-card admin-record-panel">
            <h2>{{ $record->full_name }}</h2>
            <dl class="membership-facts">
                <div><dt>Association</dt><dd>{{ $record->association_name }}</dd></div>
                <div><dt>Submitted</dt><dd>{{ $record->submitted_at ? $date($record->submitted_at) : 'Unavailable' }}</dd></div>
                <div><dt>Field Officer verification</dt><dd>{{ $record->verified_at ? 'Verified · '.$date($record->verified_at) : 'Not verified' }}</dd></div>
                <div><dt>Application status</dt><dd>{{ ucfirst($record->status) }}</dd></div>
                @if ($record->decided_at)
                    <div><dt>Decision date</dt><dd>{{ $date($record->decided_at) }}</dd></div>
                @endif
            </dl>
        </section>
        <section class="workspace-card admin-record-panel">
            <div class="admin-record-panel-heading">
                <h2>Attendance</h2>
                @if ($attendance)
                    <p>{{ min(3, $record->attendance_streak) }} of 3 qualifying meetings{{ $record->attendance_pending ? ' · Pending finalization' : '' }}</p>
                @endif
            </div>
            @if (! $attendance)
                <p>Attendance unavailable.</p>
            @elseif (! $attendance->total())
                <p>No qualifying meetings yet.</p>
            @else
                <ol>
                    @foreach ($attendance as $meeting)
                        <li><strong>{{ ucfirst($meeting['outcome']) }}</strong> · {{ $meeting['title'] }} · {{ $date($meeting['starts_at']) }}</li>
                    @endforeach
                </ol>
                <x-admin.record-pagination :records="$attendance" label="Attendance history pages" />
            @endif
        </section>
        <section class="workspace-card admin-record-panel">
            <h2>Status history</h2>
            <ol>
                @forelse ($events as $event)
                    <li><strong>{{ $event->action === 'application_accepted' ? 'Approved' : ucfirst(substr($event->action, 12)) }}</strong> · {{ $date($event->created_at) }}</li>
                @empty
                    <li>No recorded status changes.</li>
                @endforelse
            </ol>
        </section>
    </div>
@endsection
