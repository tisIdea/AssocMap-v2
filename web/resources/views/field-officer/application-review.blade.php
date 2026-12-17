@extends('layouts.field-officer')
@section('title', 'Review membership application')
@section('content')
    <p><a href="{{ route('membership-applications.index', $record->association_id) }}">Back to applications</a></p>
    <h1>{{ $record->first_name }} {{ $record->middle_name }} {{ $record->last_name }}</h1>
    <p>{{ $record->tracking_number ?? 'Application #'.$record->id }} &middot; {{ ucfirst($record->status) }} &middot; {{ min($record->attendance_streak, 3) }} of 3 consecutive qualifying meetings</p>
    <x-admin.feedback />
    <section class="workspace-card admin-record-panel">
        <h2>Identity and residence</h2>
        <p>Birth date: {{ $record->birth_date }}</p>
        <p>Valid ID: {{ $details['id_type'] ?? 'Not available' }}</p>
        <p>Residence: {{ $details['address'] ?? 'Not available' }}, {{ $details['barangay'] ?? '' }}, {{ $details['municipality'] ?? '' }}</p>
        <h2>Contact and livelihood</h2>
        <p>Email: {{ $record->contact_email }} &middot; Mobile: {{ $record->contact_number }}</p>
        <p>Livelihood: {{ $details['livelihood'] ?? 'Not available' }}</p>
        <p>Consent recorded: {{ $record->consented_at }}</p>
        <h2>Supporting documents</h2>
        <ul>
            @forelse ($documents as $index => $document)
                <li><a href="{{ route('membership-applications.document', [$record->id, $index]) }}">{{ $document['type'] }} — {{ $document['name'] }}</a></li>
            @empty
                <li>No documents are available for this record.</li>
            @endforelse
        </ul>
        @if ($record->status === 'submitted')
            <form method="POST" action="{{ route('membership-applications.verify', $record->id) }}" class="admin-project-form">
                @csrf
                <p>Confirm identity, residence and supporting documents before verifying.</p>
                <x-admin.project-field id="review-fishr" name="fishr_number" label="FishR number" :value="$record->fishr_number" maxlength="100" />
                <x-admin.project-field id="review-rsbsa" name="rsbsa_number" label="RSBSA number" :value="$record->rsbsa_number" maxlength="100" />
                <button class="workspace-button" name="verified" value="1">Verify application</button>
            </form>
        @endif
    </section>
@endsection
