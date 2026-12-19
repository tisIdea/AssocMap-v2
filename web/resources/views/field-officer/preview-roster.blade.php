@extends('layouts.field-officer')

@section('title', 'Import initial roster')
@section('main-class', 'staff-roster')

@push('scripts')
    @vite('resources/js/roster-selection.js')
@endpush

@section('content')
    @php
        $rosterUrl = route('field-officer.associations.members.index', $association);
        $uploadUrl = route('field-officer.associations.roster.create', $association);
    @endphp

    <x-admin.page-header title="Import Initial Roster" :description="$association->name.' · At least 15 distinct, valid members are required.'"
        :back="$rosterUrl" back-label="← Back to Member Roster" class="staff-roster-heading" />
    <x-admin.feedback heading="Review the roster selection." />

    <noscript><p>Enable JavaScript to submit corrections or approvals.</p></noscript>
    <form method="POST" action="{{ route('field-officer.associations.roster.store', $association) }}"
        class="staff-roster-import" data-roster-selection>
        @csrf
        <input type="hidden" name="draft" value="{{ $draftToken }}">
        <input type="hidden" name="selection" value="">

        <x-admin.roster-import-preview :rows="$rows" :columns="$columns" :approved-rows="$approvedRows" :reviewed-rows="$reviewedRows"
            :ready-count="$readyCount" :review-count="$reviewCount" :valid-count="$validCount" :filename="$filename" :replace-url="$uploadUrl">
            <button class="workspace-button roster-import-primary" type="submit" formnovalidate
                data-roster-advance data-roster-import @disabled($validCount < 15)>Import Roster</button>
            <a class="workspace-button workspace-button-secondary" href="{{ $rosterUrl }}">Cancel</a>
        </x-admin.roster-import-preview>

        <details class="staff-roster-panel staff-roster-correction roster-import-correction">
            <summary>Correct a birth date or sex</summary>
            <p class="admin-record-note">Use the row number from the preview.</p>
            <div class="staff-roster-panel-body admin-form-grid">
                <x-admin.project-field name="correction_row" label="CSV row number" type="number" min="2" max="1001" />
                <x-admin.project-field name="birth_date" label="Birth Date" type="date" />
                <x-admin.project-field name="sex" label="Sex (optional)" type="select">
                    <option value="">Not recorded</option>
                    @foreach ($sexOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.project-field>
            </div>
            <footer class="staff-roster-footer staff-member-save">
                <button class="workspace-button workspace-button-secondary" type="submit" formnovalidate
                    formaction="{{ route('field-officer.associations.roster.correct', $association) }}">Apply Correction</button>
            </footer>
        </details>
    </form>
@endsection
