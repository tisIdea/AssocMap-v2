@extends(match ($staff->staff_role) {
    'system_admin' => 'layouts.admin',
    'field_officer' => 'layouts.field-officer',
    default => 'layouts.member',
})

@section('title', $title)

@push('scripts')
    @vite('resources/js/gis-workspace.js')
@endpush

@section('content')
    @php
        $browseParams = $filters + ($records->currentPage() > 1 ? ['page' => $records->currentPage()] : []);
        $indexRoute = $routePrefix.'.index';
        $locationRoute = $routePrefix.'.locations.show';
        $projectStatus = fn ($location) => (new \App\Models\Project)->forceFill([
            'implementation_status' => $location->implementation_status,
            'actual_start_date' => $location->actual_start_date,
        ])->displayStatus();
        $formContext = ['workspace' => 'gis', 'selected_project' => $filters['project'] ?? null] + Arr::except($browseParams, 'project');
    @endphp
    <x-admin.page-header :title="$title">
        @if (!$readOnly && $projects->isNotEmpty())
            <a class="workspace-button" href="{{ route($indexRoute, array_merge($browseParams, ['view' => 'map', 'mode' => 'add'])) }}#location-details">
                <x-workspace-icon name="plus" /> Add location
            </a>
        @endif
    </x-admin.page-header>
    <x-admin.feedback heading="Review the location details." />

    @if ($records->total() || count($filters) > 1 || $selected || ($mode === 'add' && $projects->isNotEmpty()))
    <section class="workspace-card admin-record-panel gis-filter-panel" aria-label="Location filters">
        <nav class="admin-record-tabs" aria-label="GIS views">
            @foreach (['map' => 'Map', 'list' => 'Registered Locations'] as $view => $label)
                <a href="{{ route($indexRoute, array_merge($browseParams, ['view' => $view])) }}"
                    @if ($filters['view'] === $view) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        @include('gis.filters')
    </section>

    <div class="gis-workspace-grid" data-gis-workspace>
        <section class="workspace-card admin-record-panel gis-results" aria-labelledby="gis-results-heading">
            <div class="admin-record-panel-heading">
                <h2 id="gis-results-heading">{{ $filters['view'] === 'map' ? 'Location map' : 'Registered Locations' }}</h2>
                <p>{{ number_format($records->total()) }} {{ Str::plural('location', $records->total()) }}</p>
            </div>
            @if ($filters['view'] === 'map' || $editing)
                <p id="gis-map-help" class="admin-record-note">{{ $editing ? 'Click the map to place a preview pin. You can also enter coordinates in the location form.' : 'Select a pin to open its location details.' }}</p>
                <div class="gis-leaflet" data-gis-map role="region" aria-label="Project location map" aria-describedby="gis-map-help"></div>
                <div class="gis-map-toolbar">
                    <label class="gis-toggle"><input type="checkbox" data-gis-streets> Street basemap (online)</label>
                    <p data-gis-basemap-status class="admin-record-note" role="status"></p>
                </div>
            @endif
            @if ($filters['view'] === 'map' && $records->isNotEmpty())
                <details class="gis-list-alternative">
                    <summary>Browse locations on this page</summary>
                    @include('gis.locations')
                </details>
            @else
                @include('gis.locations')
            @endif
            <x-admin.record-pagination :records="$records" label="Location pages" />
        </section>

        <section class="workspace-card admin-record-panel gis-details" id="location-details" aria-labelledby="gis-details-heading" tabindex="-1">
            <div class="admin-record-panel-heading">
                <h2 id="gis-details-heading">{{ $mode === 'edit' ? 'Edit location' : ($mode === 'add' ? 'Add location' : 'Location details') }}</h2>
                @if ($selected || $mode)
                    <a href="{{ route($indexRoute, $browseParams) }}">Clear selection</a>
                @endif
            </div>
            @if ($selected)
                @include('gis.details')
            @endif
            @if ($editing)
                @include('gis.editor')
            @elseif ($mode === 'add')
                <form class="admin-stacked-form" method="GET" action="{{ route($indexRoute) }}">
                    @foreach (Arr::except($filters, 'project') as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <input type="hidden" name="mode" value="add">
                    <div class="admin-field">
                        <label for="mapping-project">Project to map</label>
                        <select id="mapping-project" name="project" required>
                            <option value="">Select a project</option>
                            @foreach ($projects as $option)
                                <option value="{{ $option->id }}">{{ $option->project_name }} · {{ $option->association_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="workspace-button" type="submit">Choose project</button>
                </form>
            @elseif (!$selected)
                <p class="admin-record-empty">Select a pin or a location in the register to see its details.</p>
            @endif
        </section>
    </div>
    @elseif ($memberMap)
        <p class="workspace-card admin-record-panel">Your association has no published project locations.</p>
    @elseif ($readOnly)
        <p class="workspace-card admin-record-panel">No project locations are registered in your workspace.</p>
    @endif
@endsection
