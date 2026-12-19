@extends('layouts.admin')

@section('title', 'Review association roster')

@section('admin-mobile-context', 'Establish Association')
@section('main-class', 'admin-association-page')

@push('scripts')
    @vite('resources/js/roster-selection.js')
@endpush

@section('content')
    @php($nameColumns = ['first_name', 'middle_name', 'last_name', 'suffix'])
    <x-admin.page-header title="Establish Association" :description="$details['name']" class="admin-association-heading" />
    @include('admin.associations.establishment-progress')

        @if ($errors->any())
            <div class="error" role="alert">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <noscript><p>Enable JavaScript to submit corrections or approvals.</p></noscript>
        <form method="POST" action="{{ route('admin.associations.store') }}"
            enctype="multipart/form-data" class="association-form" data-roster-selection
            data-establishment-form data-start-step="3">
            @csrf
            <input type="hidden" name="draft" value="{{ $draftToken }}">
            <input type="hidden" name="selection" value="">

            <section class="roster-import-step" data-establishment-step="3" aria-labelledby="roster-preview-heading">
                <header class="roster-import-step-heading">
                    <h2 id="roster-preview-heading" data-step-heading tabindex="-1">Import Initial Roster</h2>
                    <p>Approve at least 15 distinct, valid members.</p>
                </header>
                <x-admin.roster-import-preview :rows="$rows" :columns="$columns" :approved-rows="$approvedRows" :reviewed-rows="$reviewedRows"
                    :ready-count="$readyCount" :review-count="$reviewCount" :valid-count="$validCount" :filename="$filename"
                    :replace-url="route('admin.associations.create')">
                    <button class="workspace-button roster-import-primary" type="button" data-step-next data-roster-advance @disabled($validCount < 15) hidden>Next: Review &amp; Approve</button>
                    <a class="workspace-button workspace-button-secondary" href="{{ route('admin.associations.create') }}">Cancel</a>
                </x-admin.roster-import-preview>

                <details class="staff-roster roster-import-correction" data-establishment-correction>
                    <summary>Correct a birth date or sex</summary>
                    <p class="admin-record-note">Use the row number from the preview.</p>
                    <div class="admin-form-grid">
                        <x-admin.project-field name="correction_row" label="CSV row number" type="number" min="2" max="1001" />
                        <x-admin.project-field name="birth_date" label="Birth Date" type="text" maxlength="10" placeholder="YYYY-MM-DD" />
                        <x-admin.project-field name="sex" label="Sex (optional)" type="select">
                            <option value="">Not recorded</option>
                            @foreach ($sexOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-admin.project-field>
                    </div>
                    <button type="submit" formaction="{{ route('admin.associations.preview.correct') }}"
                        formenctype="application/x-www-form-urlencoded" formnovalidate class="workspace-button workspace-button-secondary">Apply correction</button>
                </details>
            </section>
            <section class="admin-establishment-panel" data-establishment-step="4" aria-labelledby="review-establishment-heading">
                <header class="admin-establishment-panel-heading">
                    <h2 id="review-establishment-heading" data-step-heading tabindex="-1">Review &amp; Approve</h2>
                    <p>Verify the association, registration reference, and Field Officer before establishing the association.</p>
                </header>
                <div class="admin-establishment-panel-body">
                    <dl class="admin-establishment-review">
                        <div><dt>Area &amp; association</dt><dd>{{ $details['name'] }}{{ isset($details['acronym']) ? ' ('.$details['acronym'].')' : '' }}</dd>
                            <dd>{{ $barangay?->municipality?->name ?? 'Unavailable' }} · {{ $barangay?->name ?? 'Unavailable' }}</dd>
                            @if (isset($details['established_on']))<dd>Date established · {{ $details['established_on'] }}</dd>@endif
                        </div>
                        <div><dt>Registration</dt><dd>{{ $details['issuing_agency'] }} · {{ $details['registration_number'] }}</dd></div>
                        <div><dt>Field Officer</dt><dd>{{ $officer ? trim($officer->first_name.' '.$officer->last_name) : 'Unavailable' }}</dd></div>
                        <div><dt>Initial roster</dt><dd>{{ number_format($validCount) }} valid {{ Str::plural('row', $validCount) }} · 15 distinct approved members required</dd></div>
                    </dl>
                <div class="admin-field">
                <label for="president_row">Current President (optional)</label>
                <select id="president_row" data-president-row>
                    <option value="">No President recorded</option>
                    @foreach ($rows as $row)
                        @if ($row['valid'])
                            <option value="{{ $row['row'] }}" @selected((string) $presidentRow === (string) $row['row'])>
                                Row {{ $row['row'] }} — {{ implode(' ', array_filter(Arr::only($row['data'], $nameColumns))) }}
                            </option>
                        @endif
                    @endforeach
                </select>
                <p class="admin-record-note">The selected President must be included in the approved roster.</p>
                </div>

                <x-admin.project-field name="registration_attachment" label="Supporting file (optional)" type="file"
                    accept=".pdf,.jpg,.jpeg,.png" help="Choose a PDF, JPG, JPEG, or PNG up to 5 MB after making any roster corrections." />
                </div>
                <footer class="admin-establishment-actions">
                    <button class="workspace-button workspace-button-secondary" type="button" data-step-back hidden>Back</button>
                    <button class="workspace-button" type="submit" @disabled($validCount < 15)>Approve &amp; Establish Association</button>
                </footer>
            </section>
        </form>
@endsection
