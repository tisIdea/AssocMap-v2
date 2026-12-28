@extends('layouts.admin')
@section('title', 'Membership Applications')
@section('content')
    <x-admin.page-header title="Membership Applications"><span class="admin-record-note">View only</span></x-admin.page-header>
    <x-admin.feedback />
    <div class="membership-monitor">
        <x-admin.record-filters :action="route('admin.workspace.member-applications')" :search="$filters['q'] ?? ''" label="Applicant name" :filtered="isset($filters['association']) || isset($filters['status'])">
            <div class="admin-field">
                <label for="association">Association</label>
                <select id="association" name="association">
                    <option value="">All associations</option>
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
        @if ($queue->isEmpty())
            <section class="workspace-card admin-record-panel">
                @if (isset($filters['association']) || isset($filters['q']) || isset($filters['status']))
                    <h2>No applications match your filters.</h2>
                @else
                    <h2>No membership applications yet.</h2>
                    <p>Submitted applications will appear here.</p>
                @endif
            </section>
        @else
            <x-admin.record-table label="Membership applications" class="admin-compact-table">
                <thead><tr>
                    <th scope="col">Applicant</th><th scope="col">Association</th><th scope="col">Submitted</th>
                    <th scope="col">FO verification</th><th scope="col">Status</th><th scope="col">Action</th>
                </tr></thead>
                <tbody>
                    @foreach ($queue as $item)
                        <tr>
                            <th scope="row">{{ $item->full_name }}</th>
                            <td data-label="Association">{{ $item->association_name }}</td>
                            <td data-label="Submitted">{{ $item->submitted_at ? \Illuminate\Support\Carbon::parse($item->submitted_at)->tz('Asia/Manila')->format('M j, Y') : 'Unavailable' }}</td>
                            <td data-label="FO verification">{{ $item->verified_at ? 'Verified' : 'Not verified' }}</td>
                            <td data-label="Status">{{ ucfirst($item->status) }}</td>
                            <td><a class="workspace-button workspace-button-secondary" href="{{ route('admin.applications.show', ['application' => $item->id] + $filters) }}" aria-label="View Details for {{ $item->full_name }}">View Details</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.record-table>
        @endif
        <x-admin.record-pagination :records="$queue" label="Application pages" />
    </div>
@endsection
