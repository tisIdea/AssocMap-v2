<div data-selected-location data-latitude="{{ $selected->latitude }}" data-longitude="{{ $selected->longitude }}">
    <div class="gis-selected-heading">
        <h3>{{ $selected->name }}</h3>
        <x-admin.status :active="$selected->published_at !== null">{{ $selected->published_at ? 'Published' : 'Unpublished' }}</x-admin.status>
    </div>
    <dl class="admin-record-facts gis-location-facts">
        <div><dt>Project</dt><dd>{{ $selected->project_name }}</dd></div>
        @if ($showProjectStatus)
            <div><dt>Project status</dt><dd>{{ $projectStatus($selected) }}</dd></div>
        @endif
        <div><dt>Association</dt><dd>{{ $selected->association_name }}</dd></div>
        <div><dt>Site barangay</dt><dd>{{ $selected->barangay }}, {{ $selected->municipality }}</dd></div>
        <div><dt>Latitude</dt><dd>{{ $selected->latitude }}</dd></div>
        <div><dt>Longitude</dt><dd>{{ $selected->longitude }}</dd></div>
    </dl>
    @if ($publicationAction)
        <form class="admin-stacked-form admin-record-panel-actions" method="POST"
            action="{{ route('projects.sites.publication', ['project' => $selected->project_id, 'site' => $selected->id, 'workspace' => 'project-map']) }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="published" value="{{ $publicationAction === 'publish' ? '1' : '0' }}">
            @if ($publicationAction === 'publish')
                <x-admin.project-field name="checked_on" label="Date location was checked" type="date"
                    :max="now('Asia/Manila')->toDateString()" required />
                <p class="admin-record-note">Publishing shares the site name, project, area, and coordinates on the public map.</p>
            @endif
            <div class="admin-record-actions">
                <button class="workspace-button" type="submit">{{ $publicationAction === 'publish' ? 'Publish location' : 'Withdraw location' }}</button>
            </div>
        </form>
    @endif
    @if (!$readOnly && !$editing)
        <div class="admin-record-actions admin-record-panel-actions">
            <a class="workspace-button workspace-button-secondary" href="{{ route('gis.locations.show', ['site' => $selected->id, 'mode' => 'edit'] + $browseParams) }}#location-details">Edit pin</a>
            <form method="POST" action="{{ route('projects.sites.publication', ['project' => $selected->project_id, 'site' => $selected->id] + $formContext) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="published" value="{{ $selected->published_at ? '0' : '1' }}">
                <button class="workspace-button" type="submit">{{ $selected->published_at ? 'Unpublish' : 'Publish' }}</button>
            </form>
        </div>
        <p class="admin-record-note admin-record-panel-actions">Saving changes makes the pin unpublished. Publishing shares the site name, project, area, and coordinates on the guest map.</p>
    @endif
</div>
