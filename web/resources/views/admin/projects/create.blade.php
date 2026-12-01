@extends('layouts.admin')

@section('title', 'New Project')

@section('content')
    <p class="admin-record-back"><a href="{{ route('admin.projects.index') }}">Back to Projects</a></p>
    <header class="dashboard-heading">
        <div>
            <h1>New Project</h1>
            <p>New projects are recorded as Aquaculture, Collective, and Not Started.</p>
        </div>
    </header>

    @if ($associations->isEmpty())
        <section class="workspace-card admin-record-panel" aria-labelledby="project-unavailable-heading">
            <h2 id="project-unavailable-heading">Project creation unavailable</h2>
            <p>Register an association before creating its first project.</p>
            <a href="{{ route('admin.associations.create') }}">Register Association</a>
        </section>
    @else
        <form method="POST" action="{{ route('admin.projects.store') }}" enctype="multipart/form-data" class="workspace-card admin-record-panel admin-project-form">
            @csrf
            @if ($errors->any())
                <p class="admin-form-alert" role="alert">The project was not saved. Review the fields below.</p>
            @endif

            <fieldset class="admin-form-section">
                <legend>Project information</legend>
                <div class="admin-form-grid">
                    <x-admin.project-field name="project_code" label="Project code" maxlength="50" required />
                    <x-admin.project-field name="project_name" label="Project name" maxlength="255" required />
                    <x-admin.project-field name="association_id" label="Association" type="select" required>
                        <option value="">Select an association</option>
                        @foreach ($associations as $association)
                            <option value="{{ $association->id }}" @selected(old('association_id') == $association->id)>
                                {{ $association->name }} ({{ $association->barangay->municipality->name }})
                            </option>
                        @endforeach
                    </x-admin.project-field>
                    <x-admin.project-field name="commodity_id" label="Commodity" type="select">
                        <option value="">{{ $commodities->isEmpty() ? 'No commodities recorded' : 'No commodity selected' }}</option>
                        @foreach ($commodities as $commodity)
                            <option value="{{ $commodity->id }}" @selected(old('commodity_id') == $commodity->id)>{{ $commodity->name }}</option>
                        @endforeach
                    </x-admin.project-field>
                    <x-admin.project-field name="production_system" label="Production system" maxlength="100" />
                </div>
                <x-admin.project-field name="project_description" label="Description" type="textarea" rows="4" maxlength="4000" />
            </fieldset>

            <fieldset class="admin-form-section">
                <legend>Planned schedule</legend>
                <div class="admin-form-grid">
                    <x-admin.project-field name="start_date" label="Start date" type="date" min="0001-01-01" max="9999-12-31" />
                    <x-admin.project-field name="expected_end_date" label="Expected end date" type="date" min="0001-01-01" max="9999-12-31" />
                </div>
            </fieldset>

            <fieldset class="admin-form-section">
                <legend>Targets</legend>
                <div class="admin-form-grid">
                    <x-admin.project-field name="expected_income" label="Expected income (PHP)" type="number" min="0" max="999999999999.99" step="0.01" />
                    <x-admin.project-field name="target_units" label="Target quantity" type="number" min="0" max="9999999999.99" step="0.01" />
                    <x-admin.project-field name="unit_label" label="Target quantity unit" maxlength="50" />
                    <x-admin.project-field name="expected_production" label="Expected production" type="number" min="0" max="999999999999.99" step="0.01" />
                    <x-admin.project-field name="production_unit" label="Production unit" maxlength="50" />
                </div>
            </fieldset>

            <fieldset class="admin-form-section">
                <legend>Approval document</legend>
                <p>Upload a PDF up to 10 MB or select an existing approval document. One is required.</p>
                <div class="admin-form-grid">
                    <x-admin.project-field name="approval_pdf" label="Upload a new PDF" type="file" accept=".pdf,application/pdf" />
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
                    <x-admin.project-field name="approval_reference_number" label="New PDF reference number (optional)" maxlength="100" />
                    <x-admin.project-field name="approval_issue_date" label="New PDF issue date (optional)" type="date" min="0001-01-01" max="9999-12-31" />
                </div>
            </fieldset>

            <div class="admin-record-actions admin-record-panel-actions">
                <button class="workspace-button" type="submit">Create Project</button>
                <a href="{{ route('admin.projects.index') }}">Cancel</a>
            </div>
        </form>
    @endif
@endsection
