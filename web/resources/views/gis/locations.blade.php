<ul class="admin-record-list gis-location-list" role="list">
    @forelse ($records as $record)
        <li class="gis-location-row">
            <div>
                <a class="admin-record-name" data-location-pin data-latitude="{{ $record->latitude }}" data-longitude="{{ $record->longitude }}"
                    data-published="{{ $record->published_at !== null ? 'true' : 'false' }}"
                    href="{{ route('gis.locations.show', ['site' => $record->id] + $browseParams) }}#location-details"
                    @if ($selected?->id === $record->id) aria-current="location" @endif>{{ $record->name }}</a>
                <p class="admin-record-note">{{ $record->project_name }} · {{ $record->barangay }}, {{ $record->municipality }}</p>
            </div>
            <x-admin.status :active="$record->published_at !== null">{{ $record->published_at ? 'Published' : 'Unpublished' }}</x-admin.status>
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
