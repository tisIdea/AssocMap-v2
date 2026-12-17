@extends($admin ? 'layouts.admin' : 'layouts.field-officer')

@section('title', 'New Project')

@section('content')
    @php($workspace = $admin ? 'admin' : 'field-officer')
    @php($projectsUrl = route($admin ? 'admin.projects.index' : 'field-officer.workspace.projects'))
    <p class="admin-record-back"><a href="{{ $projectsUrl }}">Back to Projects</a></p>
    <header class="dashboard-heading">
        <div>
            <h1>New Project</h1>
            <p>New projects are recorded as Aquaculture, Collective, and Not Started.</p>
        </div>
    </header>

    @if ($associations->isEmpty())
        <section class="workspace-card admin-record-panel" aria-labelledby="project-unavailable-heading">
            <h2 id="project-unavailable-heading">Project creation unavailable</h2>
            @if ($admin)
                <p>Register an association before creating its first project.</p>
                <a href="{{ route('admin.associations.create') }}">Register Association</a>
            @else
                <p>You need a current association assignment to create a project.</p>
            @endif
        </section>
    @else
        <form method="POST" action="{{ route($workspace.'.projects.store') }}" enctype="multipart/form-data"
            class="workspace-card admin-record-panel admin-project-form"
            data-project-intake data-preview-url="{{ route($workspace.'.projects.approval.preview') }}">
            @csrf
            @if ($errors->any())
                <p class="admin-form-alert" role="alert">The project was not saved. Review the fields below.</p>
            @endif

            @if (session('existing_project_url'))
                <p><a href="{{ session('existing_project_url') }}">Open the existing project</a></p>
            @endif
            <x-admin.project-field name="association_id" label="Association" type="select" required>
                <option value="">Select an association</option>
                @foreach ($associations as $association)
                    <option value="{{ $association->id }}" @selected(old('association_id', is_scalar($selectedAssociation) ? $selectedAssociation : null) == $association->id)>
                        {{ $association->name }} ({{ $association->barangay->municipality->name }})
                    </option>
                @endforeach
            </x-admin.project-field>

            <fieldset class="admin-form-section">
                <legend>Approval document</legend>
                <p>{{ $admin ? 'Upload a PDF up to 10 MB or select an existing approval document.' : 'Upload an approval PDF up to 10 MB.' }}</p>
                <div class="admin-form-grid">
                    <x-admin.project-field name="approval_pdf" label="Upload a new PDF" type="file" accept=".pdf,application/pdf" :required="! $admin" />
                    @if ($admin)
                        <x-admin.project-field name="approval_document_id" label="Existing approval document" type="select">
                            <option value="">{{ $approvalDocuments->isEmpty() ? 'No approval documents uploaded yet' : 'Select a document' }}</option>
                            @foreach ($approvalDocuments as $document)
                                <option value="{{ $document->id }}" @selected(old('approval_document_id') == $document->id)>
                                    {{ $document->original_filename }}
                                    @if ($document->reference_number !== null)
                                        · {{ $document->reference_number }}
                                    @endif
                                    (Document #{{ $document->id }})
                                </option>
                            @endforeach
                        </x-admin.project-field>
                    @endif
                    <x-admin.project-field name="approval_reference_number" label="New PDF reference number (optional)" maxlength="100" />
                    <x-admin.project-field name="approval_issue_date" label="New PDF issue date (optional)" type="date" min="0001-01-01" max="9999-12-31" />
                </div>
                <button type="button" class="workspace-button" data-project-preview hidden>Preview extracted values</button>
                <p data-project-preview-status role="status"></p>
            </fieldset>

            <fieldset class="admin-form-section">
                <legend>Review project information</legend>
                <div class="admin-form-grid">
                    <x-admin.project-field name="project_name" label="Project name" maxlength="255" required />
                    <x-admin.project-field name="project_acronym" label="Project acronym (optional)" maxlength="50" />
                    <x-admin.project-field name="commodity_id" label="Commodity" type="select" required>
                        <option value="">{{ $commodities->isEmpty() ? 'No commodities recorded' : 'No commodity selected' }}</option>
                        @foreach ($commodities as $commodity)
                            <option value="{{ $commodity->id }}" data-commodity="{{ $commodity->name }}" @selected(old('commodity_id') == $commodity->id)>{{ $commodity->name }}</option>
                        @endforeach
                    </x-admin.project-field>
                    <x-admin.project-field name="production_system" label="Production system" maxlength="100" required />
                    <x-admin.project-field name="estimated_delivery_duration" label="Estimated delivery duration" maxlength="100" />
                </div>
                <x-admin.project-field name="project_description" label="Description" type="textarea" rows="4" maxlength="4000" />
            </fieldset>

            @if ($admin)
            <fieldset class="admin-form-section">
                <legend>Planned schedule</legend>
                <div class="admin-form-grid">
                    <x-admin.project-field name="start_date" label="Planned start date" type="date" min="0001-01-01" max="9999-12-31" />
                    <x-admin.project-field name="expected_end_date" label="Expected end date" type="date" min="0001-01-01" max="9999-12-31" />
                </div>
                <p data-project-end-suggestion role="status"></p>
                <button type="button" class="workspace-button" data-project-use-end hidden>Use suggested end date</button>
            </fieldset>
            @endif

            <fieldset class="admin-form-section">
                <legend>Planned inputs</legend>
                <p>Review quantities, units, and live-input types. Inputs stay unscheduled until a Field Officer sets a delivery date.</p>
                @error('planned_inputs') <p class="error">{{ $message }}</p> @enderror
                <div data-project-input-rows>
                    @foreach (array_values((array) old('planned_inputs', [[]])) as $index => $input)
                        @include('projects.intake-input-row')
                    @endforeach
                </div>
                <template data-project-input-template>
                    @include('projects.intake-input-row', ['index' => '__INDEX__', 'input' => []])
                </template>
                <button type="button" class="workspace-button" data-project-add-input hidden>Add planned input</button>
            </fieldset>

            <div class="admin-record-actions admin-record-panel-actions">
                <button class="workspace-button" type="submit">Create Project</button>
                <a href="{{ $projectsUrl }}">Cancel</a>
            </div>
        </form>
    @endif
@endsection
