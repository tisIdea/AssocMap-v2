@props(['label', 'feed' => null])

@once
    @push('scripts')
        @vite('resources/js/project-map.js')
    @endpush
@endonce
<section class="project-map" aria-label="{{ $label }}" @if ($feed) data-map-feed="{{ $feed }}" @endif>
    <div class="gis-leaflet" data-gis-map role="region" aria-label="{{ $label }}"></div>
    <div class="project-map-caption">
        <p data-map-status data-gis-preview-message role="status">{{ $feed ? 'Loading published pins…' : 'Enter coordinates to preview a pin.' }}</p>
    </div>
    <div class="gis-map-toolbar">
        <label class="gis-toggle"><input type="checkbox" data-gis-streets> Street basemap (online)</label>
        <p class="admin-record-note" data-gis-basemap-status role="status"></p>
    </div>
    @if ($feed)
        <div class="project-map-controls" hidden data-map-controls>
            <button type="button" data-map-reset>Reset map</button>
            <button type="button" data-map-retry>Refresh pins</button>
        </div>
        <ul class="project-map-sites" role="list" data-map-sites></ul>
        <noscript><p>Enable JavaScript to view the map and the published site list.</p></noscript>
    @endif
</section>
