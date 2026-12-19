@extends('layouts.admin')

@use('App\Models\AssociationRegistrationReference')

@section('title', 'Establish Association')
@section('admin-mobile-context', 'Establish Association')
@section('main-class', 'admin-association-page')

@push('scripts')
    @vite('resources/js/association-geography.js')
@endpush

@section('content')
    @php
        $municipalityId = old('municipality_id', request()->query('municipality_id'));
        $barangayId = old('barangay_id', request()->query('barangay_id'));
        $officerId = old('field_officer_id', $officers->first()?->id);
        $origin = $municipalities->first(fn ($municipality) => (string) $municipality->id === request()->query('municipality_id'));
        $back = $origin ? route('admin.areas.show', $origin) : route('admin.associations.index');
        $startStep = $errors->hasAny(['name', 'acronym', 'established_on', 'municipality_id', 'barangay_id', 'issuing_agency', 'registration_number'])
            ? 1
            : ($errors->has('field_officer_id') ? 2 : ($errors->any() ? 3 : 1));
    @endphp

    <x-admin.page-header title="Establish Association" description="Register an association, assign an eligible Field Officer, and set up its initial member roster."
        :back="$origin ? $back : null" back-label="Back to Municipality Detail" class="admin-association-heading" />
    @include('admin.associations.establishment-progress')
    <x-admin.feedback heading="Check the association details and CSV." />

    <form method="POST" action="{{ route('admin.associations.preview') }}" enctype="multipart/form-data"
        data-establishment-form data-start-step="{{ $startStep }}">
        @csrf
        <section class="admin-establishment-panel" data-establishment-step="1" aria-labelledby="association-details-heading">
            <header class="admin-establishment-panel-heading">
                <h2 id="association-details-heading" data-step-heading tabindex="-1">Association details &amp; registration</h2>
                <p>Enter the association's location and official registration reference.</p>
            </header>
            <div class="admin-establishment-panel-body">
                <div class="admin-form-grid">
                    <x-admin.project-field name="name" label="Association name" maxlength="255" autocomplete="organization" required />
                    <x-admin.project-field name="acronym" label="Acronym (optional)" maxlength="50" />
                    <x-admin.project-field name="municipality_id" label="Municipality (Cebu)" type="select" required>
                        <option value="">Select a municipality</option>
                        @foreach ($municipalities as $municipality)
                            <option value="{{ $municipality->id }}" @selected(is_scalar($municipalityId) && (string) $municipalityId === (string) $municipality->id)>{{ $municipality->name }}</option>
                        @endforeach
                    </x-admin.project-field>
                    <x-admin.project-field name="barangay_id" label="Home barangay" type="select" required>
                        <option value="">Select a barangay</option>
                        @foreach ($municipalities as $municipality)
                            <optgroup label="{{ $municipality->name }}" data-municipality="{{ $municipality->id }}">
                                @foreach ($municipality->barangays as $barangay)
                                    <option value="{{ $barangay->id }}" @selected(is_scalar($municipalityId) && (string) $municipalityId === (string) $municipality->id && is_scalar($barangayId) && (string) $barangayId === (string) $barangay->id)>{{ $barangay->name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </x-admin.project-field>
                </div>
                <p class="admin-record-note">If the barangay is missing, add it in <a href="{{ route('admin.areas.index') }}">Area Management</a>.</p>

                <div class="admin-form-grid admin-establishment-registration">
                    <fieldset class="admin-establishment-agencies">
                        <legend>Registration agency <small>Required</small></legend>
                        <div class="admin-establishment-agency-options">
                            @foreach (AssociationRegistrationReference::AGENCIES as $agency)
                                <label>
                                    <input type="radio" class="workspace-sr-only" name="issuing_agency" value="{{ $agency }}"
                                        @checked(old('issuing_agency') === $agency) required
                                        @error('issuing_agency') aria-invalid="true" aria-describedby="issuing-agency-error" @enderror>
                                    <span>{{ $agency }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('issuing_agency')<p id="issuing-agency-error" class="error">{{ $message }}</p>@enderror
                    </fieldset>
                    <x-admin.project-field name="registration_number" label="Registration number" maxlength="150" required />
                    <x-admin.project-field name="established_on" label="Date established (optional)" type="date" :max="$today" />
                </div>
                <p class="admin-record-note">AssocMap records the reference manually. Add a private supporting file when saving the association.</p>
            </div>
            <footer class="admin-establishment-actions">
                <a class="workspace-button workspace-button-secondary" href="{{ $back }}">Cancel</a>
                <button class="workspace-button" type="button" data-step-next hidden>Next: Assign Field Officer</button>
            </footer>
        </section>

        <section class="admin-establishment-panel" data-establishment-step="2" aria-labelledby="assign-officer-heading">
            <header class="admin-establishment-panel-heading">
                <h2 id="assign-officer-heading" data-step-heading tabindex="-1">Assign Field Officer</h2>
                <p>{{ number_format($officers->count()) }} {{ Str::plural('eligible Field Officer', $officers->count()) }} available for an open-ended assignment.</p>
            </header>
            <div class="admin-establishment-panel-body admin-establishment-officers">
                @forelse ($officers as $officer)
                    <label class="admin-establishment-officer">
                        <input type="radio" name="field_officer_id" value="{{ $officer->id }}"
                            @checked(is_scalar($officerId) && (string) $officerId === (string) $officer->id) required
                            @error('field_officer_id') aria-invalid="true" aria-describedby="field-officer-error" @enderror>
                        <span class="workspace-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($officer->first_name, 0, 1).mb_substr($officer->last_name ?? '', 0, 1)) }}</span>
                        <strong>{{ trim($officer->first_name.' '.$officer->last_name) }}</strong>
                        <small>{{ number_format($officer->current_assignments_count) }} current {{ Str::plural('assignment', $officer->current_assignments_count) }}</small>
                    </label>
                @empty
                    <p class="admin-record-empty">No active Field Officer has capacity for an open-ended assignment.
                        <a href="{{ route('admin.invitations.index') }}">View Field Officer invitations</a>.
                    </p>
                @endforelse
                @error('field_officer_id')<p id="field-officer-error" class="error">{{ $message }}</p>@enderror
            </div>
            <footer class="admin-establishment-actions">
                <button class="workspace-button workspace-button-secondary" type="button" data-step-back hidden>Back</button>
                <button class="workspace-button" type="button" data-step-next @disabled($officers->isEmpty()) hidden>Next: Initial Roster</button>
            </footer>
        </section>

        <section class="admin-establishment-panel" data-establishment-step="3" aria-labelledby="initial-roster-heading">
            <header class="admin-establishment-panel-heading">
                <h2 id="initial-roster-heading" data-step-heading tabindex="-1">Initial Roster</h2>
                <p>Upload the initial roster for review or assign the import to the Field Officer.</p>
            </header>
            <div class="admin-establishment-panel-body">
                <fieldset class="admin-establishment-roster-options">
                    <legend>Roster setup</legend>
                    <label><input type="radio" name="roster_setup" value="import" @checked(old('roster_setup') !== 'defer')> Import during setup</label>
                    <label><input type="radio" name="roster_setup" value="defer" @checked(old('roster_setup') === 'defer')> Assign import to Field Officer</label>
                </fieldset>
                <div data-roster-option="defer">
                    <x-admin.project-field name="registration_attachment" label="Private supporting file (optional)" type="file"
                        accept=".pdf,.jpg,.jpeg,.png" help="Choose a PDF, JPG, JPEG, or PNG up to 5 MB." />
                </div>
                <div data-roster-option="import">
                    <p><a href="{{ route('admin.associations.template') }}">Download the CSV template</a></p>
                    <x-admin.project-field name="members_csv" label="Existing members CSV" type="file" accept=".csv,text/csv"
                        help="Use the suffix column for name endings such as Jr. or III. Leave it blank if the member has no suffix. Upload a UTF-8 CSV up to 2 MB and 1,000 rows. Select the file again after a validation error." />
                    <details class="admin-confirmation">
                        <summary>CSV formatting rules</summary>
                        <ul>
                            <li>Format optional RSBSA and FishR identifiers as text to preserve leading zeroes.</li>
                            <li>Contact number, email, and address are optional. Format phone numbers as text to preserve 0 or +63.</li>
                            <li>Use YYYY-MM-DD for birth dates. Each approved member must be 18 or older. You can correct missing birth dates in the preview.</li>
                            <li>For sex, enter male or female, or leave it blank.</li>
                            <li>For position, enter President, Vice President, Secretary, Treasurer, or Member. A blank position defaults to Member.</li>
                        </ul>
                    </details>
                </div>
            </div>
            <footer class="admin-establishment-actions">
                <button class="workspace-button workspace-button-secondary" type="button" data-step-back hidden>Back</button>
                <button class="workspace-button" type="submit" data-roster-submit @disabled($officers->isEmpty())
                    data-import-label="Preview roster" data-defer-label="Save association">Continue</button>
            </footer>
        </section>
    </form>
@endsection
