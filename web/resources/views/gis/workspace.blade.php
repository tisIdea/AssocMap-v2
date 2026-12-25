@extends($staff->staff_role === 'system_admin' ? 'layouts.admin' : 'layouts.field-officer')

@section('title', 'GIS Mapping')

@push('scripts')
    @vite('resources/js/gis-workspace.js')
@endpush

@section('content')
    @php
        $browseParams = $filters + ($records->currentPage() > 1 ? ['page' => $records->currentPage()] : []);
        $formContext = ['workspace' => 'gis', 'selected_project' => $filters['project'] ?? null] + Arr::except($browseParams, 'project');
    @endphp
    <x-admin.page-header title="GIS Mapping" description="Find, map, and review project locations.">
        @if ($staff->staff_role === 'field_officer' && $projects->isNotEmpty())
            <a class="workspace-button" href="{{ route('gis.index', array_merge($browseParams, ['view' => 'map', 'mode' => 'add'])) }}#location-details">
                <x-workspace-icon name="plus" /> Add location
            </a>
        @endif
    </x-admin.page-header>
    <x-admin.feedback heading="Review the location details." />

    <section class="workspace-card admin-record-panel gis-filter-panel" aria-label="Location filters">
        <nav class="admin-record-tabs" aria-label="GIS views">
            @foreach (['map' => 'Map', 'list' => 'Registered Locations'] as $view => $label)
                <a href="{{ route('gis.index', array_merge($browseParams, ['view' => $view])) }}"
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
                    <label class="gis-toggle"><input type="checkbox" data-gis-mapbox> Mapbox streets (online)</label>
                    <label class="gis-toggle"><input type="checkbox" data-gis-satellite> Mapbox satellite (online)</label>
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
                    <a href="{{ route('gis.index', $browseParams) }}">Clear selection</a>
                @endif
            </div>
            @if ($selected)
                @include('gis.details')
            @endif
            @if ($editing && ($selected || $staff->staff_role === 'field_officer'))
                @include('gis.editor')
            @elseif ($mode === 'add' && $staff->staff_role === 'field_officer')
                <form class="admin-stacked-form" method="GET" action="{{ route('gis.index') }}">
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
@endsection
