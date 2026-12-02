@extends('layouts.admin')

@section('title', 'Project sites')

@section('content')
    <x-admin.page-header title="Project sites" :description="$project->project_name"
        :back="route('admin.projects.show', $project)" back-label="Back to project">
        <a class="workspace-button workspace-button-secondary" href="{{ route('public.map') }}">View public map</a>
    </x-admin.page-header>
    <x-admin.feedback heading="Review the site details." />

    <div class="admin-record-sections">
        <section class="workspace-card admin-record-panel" aria-labelledby="site-editor-heading">
            <div class="admin-record-panel-heading"><h2 id="site-editor-heading">{{ $site ? 'Edit pin' : 'Add a pin' }}</h2></div>
            <p class="admin-record-note">Enter the site’s physical location in decimal degrees. Saving a new or edited pin makes it unpublished until you publish it.</p>
            <form class="admin-stacked-form" data-pin-editor method="POST"
                action="{{ $site ? route('projects.sites.update', [$project, $site->id]) : route('projects.sites.store', $project) }}">
                @csrf
                @if ($site) @method('PUT') @endif
                <div class="admin-form-grid">
                    <x-admin.project-field name="name" label="Site name" :value="$site?->name" maxlength="150" required />
                    <x-admin.project-field name="barangay_id" label="Site barangay" type="select" required>
                        <option value="">Select a barangay</option>
                        @foreach ($barangays as $municipality => $options)
                            <optgroup label="{{ $municipality }}">
                                @foreach ($options as $barangay)
                                    <option value="{{ $barangay->id }}" @selected((string) old('barangay_id', $site?->barangay_id ?? $project->association->barangay_id) === (string) $barangay->id)>{{ $barangay->name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </x-admin.project-field>
                    <x-admin.project-field name="latitude" label="Latitude" type="number" :value="$site?->latitude" min="-90" max="90" step="any" help="North or south, from −90 to 90." required />
                    <x-admin.project-field name="longitude" label="Longitude" type="number" :value="$site?->longitude" min="-180" max="180" step="any" help="East or west, from −180 to 180." required />
                </div>
                <div class="admin-record-actions">
                    <button class="workspace-button workspace-button-secondary" type="button" data-preview-pin hidden>Preview location</button>
                    <button class="workspace-button" type="submit">{{ $site ? 'Save pin changes' : 'Save pin' }}</button>
                    @if ($site)<a href="{{ route('admin.projects.sites', $project) }}">Cancel edit</a>@endif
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
                            <a href="{{ route('admin.projects.sites', ['project' => $project, 'edit' => $record->id]) }}">Edit pin<span class="workspace-sr-only"> {{ $record->name }}</span></a>
                            @if ($record->published_at || ($project->approval_document_id && $project->implementation_status !== 'Cancelled'))
                                <form action="{{ route('projects.sites.publication', [$project, $record->id]) }}" method="POST">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="published" value="{{ $record->published_at ? '0' : '1' }}">
                                    <button class="workspace-button {{ $record->published_at ? 'workspace-button-secondary' : '' }}" type="submit">
                                        {{ $record->published_at ? 'Unpublish' : 'Publish' }}<span class="workspace-sr-only"> {{ $record->name }}</span>
                                    </button>
                                </form>
                            @else
                                <p class="admin-record-note">Publication requires an eligible project with an approval PDF.</p>
                            @endif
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
