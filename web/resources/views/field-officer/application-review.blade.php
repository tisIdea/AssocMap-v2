@extends('layouts.field-officer')
@section('title', 'Review membership application')
@push('styles') @vite('resources/css/membership-flow.css') @endpush
@section('content')
    <div class="membership-workspace mx-auto max-w-[960px]">
    <x-membership-hero :title="$record->full_name">
        <a href="{{ route('membership-applications.index', $record->association_id) }}">Back to applications</a>
    </x-membership-hero>
    <p>{{ $record->tracking_number ?? 'Application #'.$record->id }}</p>
    <x-admin.feedback />
    <section class="workspace-card admin-record-panel" aria-label="Application progress">
        <p class="font-semibold">{{ match ($record->status) {
            'submitted' => 'Submitted · Awaiting verification',
            'verified' => 'Verified · Waiting for qualifying attendance',
            'approved' => $record->acceptance_method === 'automatic' ? 'Approved automatically' : 'Approved',
            default => ucfirst($record->status),
        } }}</p>
        <p class="mt-2 rounded-lg bg-[#edf2fa] p-4 font-semibold">{{ min($record->attendance_streak, 3) }} of 3 consecutive qualifying meetings</p>
    </section>
    <div class="grid gap-6 md:grid-cols-2">
    <section class="workspace-card admin-record-panel">
        <h2 class="mb-3 border-b border-slate-200 pb-2 !text-base">Identity and residence</h2>
        <p>Birth date: {{ $record->birth_date }}</p>
        <p>Valid ID: {{ $details['id_type'] ?? 'Not available' }}</p>
        <p>Residence: {{ $details['address'] ?? 'Not available' }}, {{ $details['barangay'] ?? '' }}, {{ $details['municipality'] ?? '' }}</p>
    </section>
    <section class="workspace-card admin-record-panel">
        <h2 class="mb-3 border-b border-slate-200 pb-2 !text-base">Contact and livelihood</h2>
        <p>Email: {{ $record->contact_email }} &middot; Mobile: {{ $record->contact_number }}</p>
        <p>Livelihood: {{ $details['livelihood'] ?? 'Not available' }}</p>
        <p>Consent recorded: {{ $record->consented_at }}</p>
        <p><a href="tel:{{ $record->contact_number }}">Call applicant</a> &middot; <a href="mailto:{{ $record->contact_email }}">Email applicant</a></p>
    </section>
    </div>
    <section class="workspace-card admin-record-panel">
        <h2>Supporting documents</h2>
        <ul>
            @forelse ($documents as $index => $document)
                <li class="border-b border-slate-200 py-3"><a href="{{ route('membership-applications.document', [$record->id, $index]) }}">{{ $document['type'] }} — {{ $document['name'] }}</a></li>
            @empty
                <li>No documents are available for this record.</li>
            @endforelse
        </ul>
        @if ($record->membership_overlap)
            <p role="status">{{ \App\Services\MembershipEligibility::OVERLAP }}</p>
        @endif
        @if ($record->status === 'submitted' || ($record->status === 'verified' && $record->distinct_identity_review_needed))
            <form method="POST" action="{{ route('membership-applications.verify', $record->id) }}" class="admin-project-form">
                @csrf
                <p>Confirm identity, residence and supporting documents before verifying. Approval also requires three consecutive qualifying meetings.</p>
                <x-admin.project-field id="review-fishr" name="fishr_number" label="FishR number" :value="$record->fishr_number" maxlength="100" />
                <x-admin.project-field id="review-rsbsa" name="rsbsa_number" label="RSBSA number" :value="$record->rsbsa_number" maxlength="100" />
                @if ($record->distinct_identity_review_needed)
                    <p id="distinct-identity-help">A roster record may match. Check the supporting records with a System Administrator if the record is outside your assigned scope.</p>
                    <label>
                        <input type="checkbox" name="distinct_identity_reviewed" value="1" required aria-describedby="distinct-identity-help">
                        I checked the records and confirmed this is a different person.
                    </label>
                @endif
                <button class="workspace-button" name="verified" value="1">Verify application</button>
            </form>
        @endif
    </section>
    </div>
@endsection
