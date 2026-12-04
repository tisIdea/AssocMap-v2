@extends('layouts.admin')

@section('title', 'Establish association')

@push('scripts')
    @vite('resources/js/association-geography.js')
@endpush

@section('content')
    <x-admin.page-header title="Establish association" description="Enter the association details and upload a roster of at least 15 distinct members."
        :back="route('admin.associations.index')" back-label="Back to associations" />
    <x-admin.feedback heading="Check the association details and CSV." />

    <form class="workspace-card admin-record-panel" method="POST" action="{{ route('admin.associations.preview') }}" enctype="multipart/form-data">
        @csrf
        <fieldset class="admin-form-section">
            <legend>Association details</legend>
            <div class="admin-form-grid">
                <x-admin.project-field name="name" label="Association name" maxlength="255" autocomplete="organization" required />
                <x-admin.project-field name="acronym" label="Acronym (optional)" maxlength="50" />
                <x-admin.project-field name="established_on" label="Date established" type="date" :max="$today" />
                <x-admin.project-field name="municipality_id" label="Municipality" type="select" required>
                    <option value="">Select a municipality</option>
                    @foreach ($municipalities as $municipality)
                        <option value="{{ $municipality->id }}" @selected(old('municipality_id') == $municipality->id)>{{ $municipality->name }}</option>
                    @endforeach
                </x-admin.project-field>
                <x-admin.project-field name="barangay_id" label="Home barangay" type="select" required>
                    <option value="">Select a barangay</option>
                    @foreach ($municipalities as $municipality)
                        <optgroup label="{{ $municipality->name }}" data-municipality="{{ $municipality->id }}">
                            @foreach ($municipality->barangays as $barangay)
                                <option value="{{ $barangay->id }}" @selected(old('barangay_id') == $barangay->id)>{{ $barangay->name }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </x-admin.project-field>
                <x-admin.project-field name="field_officer_id" label="First Field Officer" type="select" required>
                    <option value="">Select an eligible Field Officer</option>
                    @foreach ($officers as $officer)
                        <option value="{{ $officer->id }}" @selected(old('field_officer_id') == $officer->id)>
                            {{ trim($officer->first_name.' '.$officer->last_name) }}
                        </option>
                    @endforeach
                </x-admin.project-field>
            </div>
            <p class="admin-record-note">If the barangay is missing, add it in <a href="{{ route('admin.areas.index') }}">Area Management</a>.</p>
            @if ($officers->isEmpty())
                <p class="admin-record-note admin-record-panel-actions">No active Field Officer has capacity for an open-ended assignment.
                    <a href="{{ route('admin.invitations.index') }}">View Field Officer invitations</a>.</p>
            @endif
        </fieldset>

        <fieldset class="admin-form-section">
            <legend>Registration Reference</legend>
            <p class="admin-record-note">Recorded manually. AssocMap does not verify this reference with the issuing agency.</p>
            @include('admin.associations.registration-reference-fields', ['reference' => null])
            <p class="admin-record-note">You can attach a PDF, JPG, JPEG, or PNG up to 5 MB when you approve the roster.</p>
        </fieldset>

        <fieldset class="admin-form-section">
            <legend>Member roster</legend>
            <p><a href="{{ route('admin.associations.template') }}">Download the CSV template</a></p>
            <x-admin.project-field name="members_csv" label="Existing members CSV" type="file" accept=".csv,text/csv"
                help="Upload a UTF-8 CSV up to 2 MB and 1,000 rows. Select the file again if you return after a validation error." required />
            <details class="admin-confirmation">
                <summary>CSV formatting rules</summary>
                <ul>
                    <li>Format optional RSBSA and FishR identifiers as text to preserve leading zeroes.</li>
                    <li>Contact number, email, and address are optional. Format phone numbers as text to preserve 0 or +63.</li>
                    <li>Use YYYY-MM-DD for birth dates. Each approved member must be 18 or older. You can correct missing birth dates in the preview.</li>
                    <li>For sex, enter male or female, or leave it blank.</li>
                </ul>
            </details>
        </fieldset>
        <button class="workspace-button" type="submit">Preview roster</button>
    </form>
@endsection
