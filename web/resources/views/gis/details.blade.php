<div data-selected-location data-species="{{ $selected->species }}" data-published="{{ $selected->published_at ? 'true' : 'false' }}" tabindex="0" role="region" aria-label="Selected site information" data-site-id="{{ $selected->id }}" data-location="{{ $selected->barangay }}, {{ $selected->municipality }}" data-latitude="{{ $selected->latitude }}" data-longitude="{{ $selected->longitude }}">
    <div class="gis-selected-heading">
        <h3>{{ $selected->name }}</h3>
        <x-admin.status :active="$selected->published_at !== null">{{ $selected->published_at ? 'Published' : 'Unpublished' }}</x-admin.status>
    </div>
    <dl class="admin-record-facts gis-location-facts">
        <div><dt>Project</dt><dd>{{ $selected->project_name }}</dd></div>
        <div><dt>Commodity</dt><dd>{{ $selected->species ?: 'Unspecified' }}</dd></div>
        <div><dt>Farming method</dt><dd>{{ $selected->production_system ?: 'Unspecified' }}</dd></div>
        @if ($showProjectStatus || $canManage || $selected->implementation_status === 'Completed')
            <div><dt>Project status</dt><dd>{{ $projectStatus($selected) }}</dd></div>
        @endif
        <div><dt>Association</dt><dd>{{ $selected->association_name }}</dd></div>
        <div><dt>Site barangay</dt><dd>{{ $selected->barangay }}, {{ $selected->municipality }}</dd></div>
        <div><dt>Latitude</dt><dd>{{ $selected->latitude }}</dd></div>
        <div><dt>Longitude</dt><dd>{{ $selected->longitude }}</dd></div>
    </dl>
    @if ($filters['view'] === 'map')
        <x-map-directions-button />
        <x-map-directions :route-name="$memberMap ? 'member.project-map.route' : 'project-map.route'" />
    @else
        <a href="{{ route($locationRoute, ['site' => $selected->id, 'view' => 'map'] + $browseParams) }}">Show on map</a>
    @endif
    @if (!$showProjectStatus)
        @if ($canManage)
            @include('gis.photos', ['projectId' => $selected->project_id, 'compact' => true])
        @elseif ($photos->isNotEmpty())
            <x-project-gallery :photos="$photos" />
        @endif
    @endif
    @if ($publicationAction === 'publish')
        <div class="admin-record-actions">
            <a class="workspace-button workspace-button-secondary" href="{{ route($locationRoute, ['site' => $selected->id, 'mode' => 'correct']) }}#location-map">Edit Location</a>
            @if (!$dependencies)
                <form method="POST" action="{{ route('projects.sites.archive', [$selected->project_id, $selected->id]) }}"
                    data-confirm="Archive this private site? It will leave active maps. Project records and shared photos will be preserved.">
                    @csrf
                    <button class="workspace-button workspace-button-secondary" type="submit">Archive Site</button>
                </form>
            @else
                <p>Archiving is blocked by {{ implode(', ', $dependencies) }}.</p>
            @endif
        </div>
    @endif
    @if ($publicationAction)
        <form class="admin-stacked-form admin-record-panel-actions" method="POST"
            @if ($publicationAction === 'withdraw') data-confirm="Unpublishing this site will remove it from the public map. Existing project records will be preserved." @endif
            action="{{ route('projects.sites.publication', ['project' => $selected->project_id, 'site' => $selected->id, 'workspace' => 'project-map']) }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="published" value="{{ $publicationAction === 'publish' ? '1' : '0' }}">
            @if ($publicationAction === 'publish')
                <x-admin.project-field name="checked_on" label="Date location was checked" type="date"
                    :max="now('Asia/Manila')->toDateString()" required />
                <p class="admin-record-note">Publishing this location will make the site and selected project photos visible on the public map.</p>
                <p>Adding project photos is recommended but optional.</p>
            @elseif ($selected->implementation_status === 'Completed')
                <label>Privacy or safety reason for unpublishing this site
                    <textarea name="reason" required maxlength="2000"></textarea>
                </label>
            @endif
            <div class="admin-record-actions">
                <button class="workspace-button" type="submit">{{ $publicationAction === 'publish' ? 'Publish Site' : 'Unpublish Site' }}</button>
            </div>
        </form>
    @endif
</div>
