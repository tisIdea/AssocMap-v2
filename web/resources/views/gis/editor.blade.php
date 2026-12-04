@php
    $siteProject = $selected?->project_id ?? $project->id;
    $action = $selected
        ? route('projects.sites.update', ['project' => $siteProject, 'site' => $selected->id] + $formContext)
        : route('projects.sites.store', ['project' => $siteProject] + $formContext);
@endphp
@if (!$selected)
    <p class="admin-record-note">{{ $project->project_name }} · {{ $project->association_name }}</p>
@endif
<form class="admin-stacked-form" method="POST" action="{{ $action }}" data-gis-editor>
    @csrf
    @if ($selected) @method('PUT') @endif
    <x-admin.project-field name="name" label="Site name" :value="$selected?->name" maxlength="150" required />
    <x-admin.project-field name="barangay_id" label="Site barangay" type="select"
        help="Choose the barangay where the pin is physically located." required>
        <option value="">Select a barangay</option>
        @foreach ($barangays as $options)
            <optgroup label="{{ $options->first()->municipality->name }}">
                @foreach ($options as $barangay)
                    <option value="{{ $barangay->id }}" @selected(old('barangay_id', $selected?->barangay_id) == $barangay->id)>{{ $barangay->name }}</option>
                @endforeach
            </optgroup>
        @endforeach
    </x-admin.project-field>
    <div class="gis-coordinate-fields">
        <x-admin.project-field name="latitude" label="Latitude" type="number" :value="$selected?->latitude" min="-90" max="90" step="any" required />
        <x-admin.project-field name="longitude" label="Longitude" type="number" :value="$selected?->longitude" min="-180" max="180" step="any" required />
    </div>
    <p class="admin-record-note" data-gis-preview-message role="status">Enter coordinates or click the map to preview the pin.</p>
    <div class="admin-record-actions">
        <button class="workspace-button workspace-button-secondary" type="button" data-gis-preview hidden>Preview location</button>
        <button class="workspace-button" type="submit">{{ $selected ? 'Save pin changes' : 'Save pin' }}</button>
    </div>
    <p class="admin-record-note">Saving requires an internet connection.</p>
</form>
