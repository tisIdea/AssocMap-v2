<ul class="admin-record-list gis-location-list" role="list">
    @forelse ($records as $record)
        <li class="gis-location-row">
            <div>
                <a class="admin-record-name" data-location-pin data-species="{{ $record->species }}" data-latitude="{{ $record->latitude }}" data-longitude="{{ $record->longitude }}"
                    data-published="{{ $record->published_at !== null ? 'true' : 'false' }}"
                    @if ($showProjectStatus) data-project-status="{{ $projectStatus($record) }}" @endif
                    href="{{ route($locationRoute, ['site' => $record->id] + $browseParams) }}#location-details"
                    @if ($selected?->id === $record->id) aria-current="location" @endif>{{ $record->name }}</a>
                <p class="admin-record-note">{{ $record->project_name }} @if (! $showProjectStatus && $record->implementation_status === 'Completed')· Completed @endif· {{ $record->barangay }}, {{ $record->municipality }}</p>
                @if ($canManage)
                    <a href="{{ route($locationRoute, ['site' => $record->id] + $browseParams) }}#location-details" aria-label="View Details for {{ $record->name }}">View Details</a>
                @endif
            </div>
            @if ($showProjectStatus)
                <span class="admin-record-badge">{{ $projectStatus($record) }}</span>
            @else
                <x-admin.status :active="$record->published_at !== null">{{ $record->published_at ? 'Published' : 'Unpublished' }}</x-admin.status>
            @endif
        </li>
    @empty
        <li class="admin-record-empty">
            @if ($projects->isEmpty())
                No eligible projects are available in your workspace.
            @elseif (count($filters) > 1)
                No locations match these filters.
            @else
                No locations are registered on this page.
            @endif
        </li>
    @endforelse
</ul>
