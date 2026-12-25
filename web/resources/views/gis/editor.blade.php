<p class="admin-record-note">{{ $selected?->project_name ?? $project->project_name }} · {{ $selected?->association_name ?? $project->association_name }}</p>
<form class="admin-stacked-form" method="POST" data-gis-editor
    action="{{ $selected ? route('projects.sites.correct', [$selected->project_id, $selected->id]) : route('projects.sites.store', ['project' => $project->id, 'workspace' => $routePrefix]) }}">
    @csrf
    @if ($selected)
        @method('PATCH')
        <input type="hidden" name="previous_latitude" value="{{ $selected->latitude }}">
        <input type="hidden" name="previous_longitude" value="{{ $selected->longitude }}">
        <p>Correct the pin for this physical site. If operations moved elsewhere, record a separate site to preserve the original history.</p>
        @if ($dependencies)
            <p class="admin-record-note">This correction keeps the site's {{ implode(', ', $dependencies) }} linked.</p>
        @endif
    @else
        <input type="hidden" name="operation_key" value="{{ old('operation_key', (string) Str::uuid()) }}">
    @endif
    <x-admin.project-field name="name" label="Site name" :value="$selected?->name" maxlength="150" required />
    <x-admin.project-field name="municipality_id" label="Municipality" type="select" required>
        <option value="">Select a municipality</option>
        @foreach ($barangays as $id => $options)
            <option value="{{ $id }}" @selected(old('municipality_id', $selected?->municipality_id) == $id)>{{ $options->first()->municipality->name }}</option>
        @endforeach
    </x-admin.project-field>
    <x-admin.project-field name="barangay_id" label="Site barangay" type="select"
        help="Choose the barangay where the pin is physically located." required>
        <option value="">Select a barangay</option>
        @foreach ($barangays as $options)
            <optgroup label="{{ $options->first()->municipality->name }}">
                @foreach ($options as $barangay)
                    <option data-parent="{{ $barangay->municipality_id }}" value="{{ $barangay->id }}" @selected(old('barangay_id', $selected?->barangay_id) == $barangay->id)>{{ $barangay->name }}</option>
                @endforeach
            </optgroup>
        @endforeach
    </x-admin.project-field>
    <div class="gis-coordinate-fields">
        <x-admin.project-field name="latitude" label="Latitude" :value="$selected?->latitude" type="number" min="9.41" max="11.35" step="any" required />
        <x-admin.project-field name="longitude" label="Longitude" :value="$selected?->longitude" type="number" min="123.30" max="124.67" step="any" required />
    </div>
    @if ($selected)
        <dl class="admin-record-facts gis-location-facts">
            <div><dt>Previous coordinates</dt><dd>{{ $selected->latitude }}, {{ $selected->longitude }}</dd></div>
            <div><dt>Proposed coordinates</dt><dd><output data-proposed-coordinates for="latitude longitude">{{ $selected->latitude }}, {{ $selected->longitude }}</output></dd></div>
        </dl>
        <label><input type="checkbox" name="same_site" value="1" required> I confirm these coordinates identify the same physical site.</label>
        @error('same_site')<p class="error">{{ $message }}</p>@enderror
    @endif
    <p class="admin-record-note" data-gis-preview-message role="status">Enter coordinates or click the map to preview the pin.</p>
    <div class="admin-record-actions">
        <button class="workspace-button workspace-button-secondary" type="button" data-gis-preview hidden>Preview location</button>
        <button class="workspace-button workspace-button-secondary" type="button" data-gis-gps>Use Current Location</button>
        <button class="workspace-button" type="submit">{{ $selected ? 'Save Location' : 'Save private pin' }}</button>
        @if ($selected)
            <a class="workspace-button workspace-button-secondary" href="{{ route($locationRoute, $selected->id) }}#location-map">Cancel</a>
        @endif
    </div>
    <p class="admin-record-note">Saving requires an internet connection.</p>
</form>
