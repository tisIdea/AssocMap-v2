@extends('layouts.admin')

@section('title', 'Map Locations')

@section('content')
    <x-admin.page-header title="Map Locations" :description="$project->project_name"
        :back="route('admin.projects.show', $project)" back-label="Back to project">
        <a class="workspace-button workspace-button-secondary" href="{{ route('public.map') }}">View public map</a>
    </x-admin.page-header>
    <x-admin.feedback heading="Review the site details." />

    <div class="admin-record-sections">
        <section class="workspace-card admin-record-panel" aria-labelledby="site-editor-heading">
            <div class="admin-record-panel-heading"><h2 id="site-editor-heading">Add a pin</h2></div>
            <p class="admin-record-note">Enter the site’s physical location in decimal degrees. New pins are private until a checked location is published.</p>
            <form class="admin-stacked-form" data-pin-editor method="POST"
                action="{{ route('projects.sites.store', ['project' => $project, 'workspace' => 'gis']) }}">
                @csrf
                <input type="hidden" name="operation_key" value="{{ old('operation_key', (string) Str::uuid()) }}">
                <div class="admin-form-grid">
                    <x-admin.project-field name="name" label="Site name" maxlength="150" required />
                    <x-admin.project-field name="barangay_id" label="Site barangay" type="select" required>
                        <option value="">Select a barangay</option>
                        @foreach ($barangays as $municipality => $options)
                            <optgroup label="{{ $municipality }}">
                                @foreach ($options as $barangay)
                                    <option value="{{ $barangay->id }}" @selected((string) old('barangay_id', $project->association->barangay_id) === (string) $barangay->id)>{{ $barangay->name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </x-admin.project-field>
                    <x-admin.project-field name="latitude" label="Latitude" type="number" min="9.41" max="11.35" step="any" required />
                    <x-admin.project-field name="longitude" label="Longitude" type="number" min="123.30" max="124.67" step="any" required />
                </div>
                <div class="admin-record-actions">
                    <button class="workspace-button workspace-button-secondary" type="button" data-preview-pin hidden>Preview location</button>
                    <button class="workspace-button" type="submit">Save private pin</button>
                </div>
                <x-project-map label="Pin location preview" />
            </form>
        </section>

        <section class="workspace-card admin-record-panel" aria-labelledby="project-pins-heading">
            <div class="admin-record-panel-heading">
                <h2 id="project-pins-heading">Saved pins</h2>
                <p>{{ $records->total() }} {{ Str::plural('pin', $records->total()) }}</p>
            </div>
            <ul class="admin-record-list" role="list">
                @forelse ($records as $record)
                    <li class="admin-record-row">
                        <div>
                            <strong>{{ $record->name }}</strong>
                            <p class="admin-record-note">{{ $record->latitude }}, {{ $record->longitude }}</p>
                        </div>
                        <div class="admin-record-actions">
                            <x-admin.status :active="$record->published_at !== null">{{ $record->published_at ? 'Published' : 'Unpublished' }}</x-admin.status>
                            <a href="{{ route('project-map.locations.show', $record->id) }}">View on Project Map<span class="workspace-sr-only"> {{ $record->name }}</span></a>
                        </div>
                    </li>
                @empty
                    <li class="admin-record-empty">No pins saved. Enter the physical site above to add the first one.</li>
                @endforelse
            </ul>
            <x-admin.record-pagination :records="$records" label="Project site pages" />
        </section>
    </div>
@endsection
