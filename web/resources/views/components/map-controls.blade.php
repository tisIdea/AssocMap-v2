@props(['guest' => false])
@php
    $token = config('services.mapbox.public_token');
    $publicToken = is_string($token) && preg_match('/\Apk\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/', $token) ? $token : '';
@endphp

<div class="map-app-layers" data-mapbox-token="{{ $publicToken }}">
    <button type="button" class="map-layer-trigger" data-layer-toggle aria-controls="public-map-layers" aria-expanded="false">
        <x-icon name="layers" /><span data-layer-label>Coastline</span>
    </button>
    <div id="public-map-layers" class="map-layer-options" role="group" aria-label="Basemaps" hidden>
        @foreach (['coastline' => 'Coastline', 'detailed' => 'Mapbox streets', 'satellite' => 'Satellite', 'street' => 'OpenStreetMap'] as $layer => $label)
            <button type="button" data-map-layer="{{ $layer }}" aria-pressed="false" @if(in_array($layer, ['detailed', 'satellite'], true) && $publicToken === '') disabled title="A public Mapbox token is unavailable" @endif>
                <span class="map-layer-preview map-layer-preview-{{ $layer }}" aria-hidden="true"></span>{{ $label }}
            </button>
        @endforeach
    </div>
    <p data-gis-basemap-status role="status"></p>
</div>
<div class="map-app-controls" data-map-controls hidden>
    <div class="map-compass" aria-label="North is up" role="img" title="North is up">
        <span>N</span><span class="map-compass-needle" data-compass-needle aria-hidden="true">↑</span>
    </div>
    <div class="map-control-group">
        <button type="button" data-map-locate aria-label="My location" title="My location"><x-icon name="map-pin-outline" /></button>
    </div>
    <p class="map-location-status" data-location-status role="status"></p>
    <div class="map-control-group" role="group" aria-label="Map view">
        @if ($guest)
            <button type="button" data-map-retry aria-label="Refresh pins" title="Refresh pins"><x-icon name="refresh-cw" /></button>
        @endif
        <button type="button" data-map-reset aria-label="Reset map" title="Reset map"><x-icon name="map" /></button>
    </div>
    <div class="map-control-group" role="group" aria-label="Map zoom">
        <button type="button" data-zoom-in aria-label="Zoom in" title="Zoom in"><x-icon name="plus" /></button>
        <button type="button" data-zoom-out aria-label="Zoom out" title="Zoom out"><x-icon name="minus" /></button>
    </div>
</div>
