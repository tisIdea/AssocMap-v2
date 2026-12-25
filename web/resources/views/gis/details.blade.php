<div data-selected-location data-latitude="{{ $selected->latitude }}" data-longitude="{{ $selected->longitude }}">
    <div class="gis-selected-heading">
        <h3>{{ $selected->name }}</h3>
        <x-admin.status :active="$selected->published_at !== null">{{ $selected->published_at ? 'Published' : 'Unpublished' }}</x-admin.status>
    </div>
    <dl class="admin-record-facts gis-location-facts">
        <div><dt>Project</dt><dd>{{ $selected->project_name }}</dd></div>
        <div><dt>Association</dt><dd>{{ $selected->association_name }}</dd></div>
        <div><dt>Site barangay</dt><dd>{{ $selected->barangay }}, {{ $selected->municipality }}</dd></div>
        <div><dt>Latitude</dt><dd>{{ $selected->latitude }}</dd></div>
        <div><dt>Longitude</dt><dd>{{ $selected->longitude }}</dd></div>
    </dl>
    @if (!$editing)
        <div class="admin-record-actions admin-record-panel-actions">
            <a class="workspace-button workspace-button-secondary" href="{{ route('gis.locations.show', ['site' => $selected->id, 'mode' => 'edit'] + $browseParams) }}#location-details">Edit pin</a>
        </div>
        <p class="admin-record-note admin-record-panel-actions">Saving an eligible pin as a Field Officer shares it on the public map.</p>
    @endif
</div>
