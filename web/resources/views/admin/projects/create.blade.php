@extends($admin ? 'layouts.admin' : 'layouts.field-officer')
@section('title', $supplement ? 'Add approved provision' : 'Register approved project')

@push('styles')
    @vite('resources/css/projects/approval-intake.css')
@endpush

@section('content')
    @php
        $workspace = $admin ? 'admin' : 'field-officer';
        $projectsUrl = route($admin ? 'admin.projects.index' : 'field-officer.workspace.projects');
        $backUrl = $supplement ? route($workspace.'.projects.show', $supplement) : $projectsUrl;
        $steps = ['Beneficiary', 'Approval document', 'Project details', 'Allocations', 'Confirmation'];
    @endphp
    <x-admin.page-header :title="$supplement ? 'Add approved provision' : 'Register approved project'"
        description="Record an externally approved BFAR SAAD project and its documented beneficiary allocations."
        :back="$backUrl" :back-label="$supplement ? 'Back to project' : 'Back to projects'" />

    @if ($supplement)
        <section class="workspace-card admin-record-panel approval-existing" aria-label="Existing project">
            <h2>{{ $supplement->project_name }}</h2>
            <p>{{ $supplement->project_code }} · {{ $selectedAssociation->name }} · {{ $supplement->commodity?->name }} · {{ $supplement->production_system }}</p>
            <x-project-status :status="$supplement->workflow_status" />
        </section>
    @endif

    @if ($associations->isEmpty() || $commodities->isEmpty())
        <section class="workspace-card admin-record-panel" aria-labelledby="registration-unavailable">
            <h2 id="registration-unavailable">Registration unavailable</h2>
            @if ($associations->isEmpty())
                <p>{{ $admin ? 'An eligible Cebu association is required.' : 'A current assignment to an eligible Cebu association is required.' }}</p>
                @if ($admin)<a class="admin-record-name" href="{{ route('admin.associations.create') }}">Register an association</a>@endif
            @else
                <p>The approved commodity catalog has no entries. Registration becomes available after the approved catalog is populated.</p>
            @endif
        </section>
    @else
        <noscript><p class="workspace-notice">Enable JavaScript to upload and review an approval document.</p></noscript>
        <form data-project-intake class="approval-intake" hidden novalidate
            data-review-url="{{ route('projects.approval-reviews.store') }}"
            data-admin="{{ $admin ? 'true' : 'false' }}" data-supplement="{{ $supplement?->id }}">
            @csrf
            <ol class="workspace-card approval-steps" aria-label="Registration steps">
                @foreach ($steps as $label)
                    <li data-step-label @if ($loop->first) aria-current="step" @endif>
                        <span class="approval-step-number">{{ $loop->iteration }}</span><span>{{ $label }}</span>
                    </li>
                @endforeach
            </ol>
            <p class="admin-record-note"><span class="project-required">*</span> Required field</p>
            <div class="approval-messages">
                <p data-live role="status" aria-live="polite" hidden></p>
                <div data-errors class="approval-errors" role="alert" tabindex="-1" hidden>
                    <p data-error-summary></p>
                    <ul data-error-list></ul>
                </div>
            </div>

            <section class="workspace-card admin-record-panel" data-step="0" aria-labelledby="approval-beneficiary">
                <h2 id="approval-beneficiary" tabindex="-1">Select beneficiary association</h2>
                <div class="approval-grid">
                    <x-admin.project-field name="association_id" label="Eligible association" type="select" required :disabled="$supplement !== null">
                        <option value="">Select an association</option>
                        @foreach ($associations as $association)
                            <option value="{{ $association->id }}" @selected($selectedAssociation?->is($association))>
                                {{ $association->name }} ({{ $association->barangay?->municipality?->name }})
                            </option>
                        @endforeach
                    </x-admin.project-field>
                    <x-admin.project-field name="selected_year" label="Program year" type="number" min="1" max="9999" step="1" required />
                </div>
                <div class="admin-record-actions approval-actions">
                    <a href="{{ $backUrl }}">Cancel</a>
                    <button type="button" class="workspace-button" data-action="beneficiary">Continue to document</button>
                </div>
            </section>

            <section class="workspace-card admin-record-panel" data-step="1" aria-labelledby="approval-document" hidden>
                <h2 id="approval-document" tabindex="-1">Approval document</h2>
                <p class="admin-record-note">Upload the signed digital BFAR approval PDF or reuse an authorized source.</p>
                <fieldset class="approval-source-options">
                    <legend>Document source</legend>
                    <label><input type="radio" name="source" value="upload" checked> Upload a new PDF</label>
                    <label><input type="radio" name="source" value="existing"> Select an existing document</label>
                </fieldset>
                <div class="approval-upload" data-upload>
                    <x-admin.project-field name="approval_pdf" required label="Browse for approval PDF" type="file"
                        accept=".pdf,application/pdf" help="Digital PDF only. Maximum file size 10 MiB." />
                </div>
                <div data-reuse hidden>
                    <x-admin.project-field name="approval_document_id" required label="Existing approval document" type="select">
                        <option value="">Select a document</option>
                    </x-admin.project-field>
                    <p class="admin-record-note" data-source-note></p>
                </div>
                <div class="approval-progress" data-progress hidden>
                    <label for="approval-upload-progress">Uploading approval PDF</label>
                    <progress id="approval-upload-progress" max="100"></progress>
                </div>
                <div class="approval-note" data-review-state hidden>
                    <p data-review-message role="status"></p>
                    <ul data-review-warnings></ul>
                    @if ($admin)
                        <a data-source-link class="admin-record-name" hidden>Download private approval PDF</a>
                    @endif
                </div>
                <div class="admin-record-actions approval-actions">
                    <button type="button" class="workspace-button workspace-button-secondary" data-action="back">Back</button>
                    <button type="button" class="workspace-button workspace-button-secondary" data-action="restart" hidden>Change document</button>
                    <button type="button" class="workspace-button workspace-button-secondary" data-action="poll" hidden>Check extraction status</button>
                    <button type="button" class="workspace-button workspace-button-secondary" data-action="retry" hidden>Retry extraction</button>
                    <button type="button" class="workspace-button" data-action="upload">Submit for extraction</button>
                    <button type="button" class="workspace-button" data-action="load-review" hidden>Review project details</button>
                </div>
            </section>

            <section class="workspace-card admin-record-panel" data-step="2" aria-labelledby="approval-project-details" hidden>
                <h2 id="approval-project-details" tabindex="-1">Review project details</h2>
                <p class="admin-record-note" data-match-status></p>
                <ul data-selection-warnings class="approval-warnings"></ul>
                @if ($admin)
                    <p><a data-source-link class="admin-record-name" hidden>Download private approval PDF</a></p>
                @endif
                <div data-multiple hidden>
                    <x-admin.project-field name="suggestion" required label="Project from the approval" type="select"></x-admin.project-field>
                </div>
                <p class="approval-note" data-suggestion-status hidden></p>
                <div class="admin-record-actions" data-manual hidden>
                    <button type="button" class="workspace-button workspace-button-secondary" data-action="manual">Enter verified details manually</button>
                </div>
                <div data-project-fields hidden>
                    <div class="approval-grid">
                        <x-admin.project-field name="project_name" label="Project name" maxlength="200" required />
                        <x-admin.project-field name="commodity" label="Commodity" type="select" required>
                            <option value="">Select a commodity</option>
                            @foreach ($commodities as $commodity)
                                <option value="{{ $commodity->name }}">{{ $commodity->name }}</option>
                            @endforeach
                        </x-admin.project-field>
                        <x-admin.project-field name="production_system" label="Production system" maxlength="100" required />
                        <x-admin.project-field name="target_units" label="Target production units" type="number" min="0.01" max="9999999999.99" step="0.01" required />
                        <x-admin.project-field name="project_duration" label="Culture duration" maxlength="18" placeholder="e.g. 6 months" required />
                        <x-admin.project-field name="program_year" label="Program year" type="number" min="1" max="9999" step="1" required />
                        <x-admin.project-field name="issue_date" label="Approval issue date" type="date" min="0001-01-01" :max="now('Asia/Manila')->toDateString()" required />
                        <x-admin.project-field name="reference_number" label="Approval reference (optional)" maxlength="100" />
                    </div>
                    <x-admin.project-field name="review_note" label="Project review note" type="textarea" maxlength="1000" rows="2"
                        help="For manual or corrected details, identify where you verified the information." />
                </div>
                <div class="admin-record-actions approval-actions">
                    <button type="button" class="workspace-button workspace-button-secondary" data-action="back">Back</button>
                    <button type="button" class="workspace-button" data-action="allocations" hidden>Review allocations</button>
                </div>
            </section>

            <section class="workspace-card admin-record-panel" data-step="3" aria-labelledby="approval-allocations" hidden>
                <div class="approval-heading-row">
                    <div>
                        <h2 id="approval-allocations" tabindex="-1">Review approved allocations</h2>
                        <p class="admin-record-note">Verify every source line for this beneficiary, including items provided free of charge.</p>
                    </div>
                    <button type="button" class="workspace-button workspace-button-secondary" data-action="add-line">Add documented input</button>
                </div>
                <p data-empty-lines>No approved input lines to review yet.</p>
                <div class="approval-allocation-head" aria-hidden="true">
                    <span>Input item</span><span>Category</span><span>Quantity</span><span>Unit</span>
                </div>
                <div data-lines></div>
                <template data-line-template>
                    <fieldset class="approval-allocation" data-line>
                        <legend data-line-label>Approved input</legend>
                        <div class="approval-allocation-fields">
                            <label>Input item <input data-field="item" maxlength="150" required></label>
                            <label>Category
                                <select data-field="category" required>
                                    <option value="">Select category</option>
                                    @foreach (\App\Models\ProjectInputCategory::cases() as $category)
                                        <option value="{{ $category->value }}">{{ Str::headline($category->value) }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Quantity <input data-field="quantity" type="number" min="0.001" max="9999999999999.999" step="0.001" required></label>
                            <label>Unit <input data-field="unit" maxlength="50" required></label>
                        </div>
                        <p class="admin-record-note" data-line-source></p>
                        <div class="approval-grid">
                            <label>Evidence reference <input data-field="source_reference" maxlength="150" placeholder="e.g. Schedule A, p. 3"></label>
                            <label>Correction or manual entry note <input data-field="review_note" maxlength="1000"></label>
                        </div>
                        <button type="button" class="workspace-button workspace-button-secondary" data-action="remove-line">Remove input</button>
                    </fieldset>
                </template>
                <div class="admin-record-actions approval-actions">
                    <button type="button" class="workspace-button workspace-button-secondary" data-action="back">Back</button>
                    <button type="button" class="workspace-button" data-action="confirm-step">Continue to confirmation</button>
                </div>
            </section>

            <section class="workspace-card admin-record-panel" data-step="4" aria-labelledby="approval-confirmation" hidden>
                <h2 id="approval-confirmation" tabindex="-1">Confirm approved allocations</h2>
                <p class="approval-note" data-destination></p>
                <dl class="approval-grid admin-record-facts" data-confirm-details></dl>
                <div class="approval-summary-list">
                    <table>
                        <caption>Reviewed input allocations</caption>
                        <thead><tr><th scope="col">Input item</th><th scope="col">Category</th><th scope="col">Approved quantity</th><th scope="col">Evidence</th></tr></thead>
                        <tbody data-confirm-lines></tbody>
                    </table>
                </div>
                <fieldset class="approval-confirm-options" data-confirm-options>
                    <legend>Confirmation</legend>
                    <label data-intervention hidden><input type="checkbox" name="new_intervention_confirmed"> I verified a separately approved new intervention.</label>
                    <label><input type="checkbox" name="bfar_approved" required> I verified the external BFAR approval for this beneficiary.</label>
                    <label><input type="checkbox" name="reviewed" required> I checked the project details and all allocation lines against the approval document.</label>
                </fieldset>
                <div class="admin-record-actions approval-actions">
                    <button type="button" class="workspace-button workspace-button-secondary" data-action="back">Back</button>
                    <button type="button" class="workspace-button workspace-button-secondary" data-action="confirm-step">Refresh project match</button>
                    <button type="submit" class="workspace-button" data-confirm disabled>Confirm and register</button>
                </div>
            </section>
        </form>
    @endif
@endsection
