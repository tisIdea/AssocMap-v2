@extends($role === 'field_officer' ? 'layouts.field-officer' : 'layouts.member')
@section('title', $attendanceOnly ? 'Applicants' : 'Membership Applications')
@section('main-class', 'membership-monitor')
@push('styles') @vite('resources/css/membership-flow.css') @endpush
@if ($role !== 'field_officer')
    @push('styles') @vite('resources/css/admin/dashboard.css') @endpush
@endif
@section('content')
    @php($officer = $role === 'field_officer')
    <x-admin.page-header :title="$attendanceOnly ? 'Applicants' : 'Membership Applications'">
        @if ($attendanceOnly)
            <a class="workspace-button" href="{{ route('member.meetings', request()->route('association')) }}">Manage meeting attendance</a>
        @endif
    </x-admin.page-header>
    <x-admin.feedback />
    @if ($officer)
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
                <label for="status">Application status</label>
                <select id="status" name="status">
                    <option value="">All statuses</option>
                    @foreach (['submitted', 'verified', 'approved', 'declined', 'returned', 'withdrawn'] as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
        </x-admin.record-filters>
    @endif

    @if ($queue->isEmpty())
        <section class="workspace-card admin-record-panel">
            <h2>{{ $officer ? 'No applications match your current assignments and filters.' : 'No membership applications recorded.' }}</h2>
        </section>
    @else
        <x-admin.record-table label="Membership applications" class="admin-compact-table application-queue">
            <thead>
                <tr>
                    <th scope="col">Applicant</th>
                    @if ($officer)<th scope="col">Association</th>@endif
                    <th scope="col">Submitted</th>
                    <th scope="col">Status</th>
                    @if ($officer)<th scope="col">Action</th>@endif
                </tr>
            </thead>
            <tbody>
                @foreach ($queue as $application)
                    <tr>
                        <th scope="row">
                            {{ $application->full_name }}
                            @if ($officer)
                                <span class="block admin-record-note">Application reference: <span class="block">{{ $application->tracking_number ?? 'Not recorded' }}</span></span>
                            @elseif ($application->tracking_number ?? null)
                                <span class="block admin-record-note">{{ $application->tracking_number }}</span>
                            @endif
                        </th>
                        @if ($officer)
                            <td data-label="Association">
                                <div>
                                    {{ $application->association_name }}
                                    <span class="block admin-record-note">{{ isset($application->residence) ? 'Residence: '.$application->residence : 'Association location: '.$application->barangay.', '.$application->municipality }}</span>
                                </div>
                            </td>
                        @endif
                        <td data-label="Submitted">{{ $application->submitted_at ? \Illuminate\Support\Carbon::parse($application->submitted_at)->tz('Asia/Manila')->format('M j, Y, g:i A') : 'Submission date unavailable' }}</td>
                        <td data-label="Status">
                            <div>
                                <x-admin.status :active="$application->status === 'approved'">{{ ucfirst($application->status) }}</x-admin.status>
                                <p class="admin-record-note">{{ isset($application->attendance_streak) ? min($application->attendance_streak, 3).' of 3 qualifying meetings' : 'Attendance unavailable' }}</p>
                                @if ($application->attendance_pending && in_array($application->status, ['submitted', 'verified', 'returned'], true))
                                    <strong>Pending Finalization</strong>
                                @endif
                                @if ($application->acceptance_method ?? null)
                                    <p class="admin-record-note">Accepted {{ $application->acceptance_method === 'automatic' ? 'automatically' : 'manually' }}</p>
                                @endif
                            </div>
                        </td>
                        @if ($officer)
                            <td>
                                @php($action = $application->status === 'submitted' ? 'Review and verify' : 'View record')
                                <a @class(['workspace-button', 'workspace-button-secondary' => $application->status !== 'submitted'])
                                   href="{{ route('membership-applications.review', $application->id) }}"
                                   aria-label="{{ $action }} for {{ $application->full_name }}">{{ $action }}</a>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </x-admin.record-table>
    @endif
    <x-admin.record-pagination :records="$queue" label="Application pages" />
@endsection
