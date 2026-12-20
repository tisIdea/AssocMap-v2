@props(['label', 'feed' => null, 'discovery' => false])

@once
    @push('scripts')
        @vite('resources/js/project-map.js')
    @endpush
@endonce
<section class="project-map {{ $discovery ? 'project-map-discovery' : '' }}" aria-label="{{ $label }}" @if ($feed) data-map-feed="{{ $feed }}" @endif @if ($discovery) data-association-url="{{ route('public.map.association', ['association' => '__id__']) }}" @endif>
    @if ($discovery)<div class="map-canvas-panel">@endif
    <div class="gis-leaflet" data-gis-map role="region" aria-label="{{ $label }}"></div>
    <div class="project-map-caption">
        <p data-map-status data-gis-preview-message role="status">{{ $feed ? 'Loading published pins…' : 'Enter coordinates to preview a pin.' }}</p>
    </div>
    <div class="gis-map-toolbar">
        <label class="gis-toggle"><input type="checkbox" data-gis-streets> Street basemap (online)</label>
        <label class="gis-toggle"><input type="checkbox" data-gis-mapbox> Mapbox streets (online)</label>
        <label class="gis-toggle"><input type="checkbox" data-gis-satellite> Mapbox satellite (online)</label>
        <p class="admin-record-note" data-gis-basemap-status role="status"></p>
    </div>
    @if ($feed)
        <div class="project-map-controls" hidden data-map-controls>
            <button type="button" data-map-reset>Reset map</button>
            <button type="button" data-map-retry>Refresh pins</button>
        </div>
        @if ($discovery)</div><aside class="map-discovery-sidebar" aria-label="Association information"><div data-association-details aria-live="polite"><h2>Explore associations</h2><p>Select a published location to learn about its association.</p></div><h2>Published locations</h2>@endif
        <ul class="project-map-sites" role="list" data-map-sites></ul>
        @if ($discovery)</aside>@endif
        <noscript><p>Enable JavaScript to view the map and the published site list.</p></noscript>
    @endif
</section>
