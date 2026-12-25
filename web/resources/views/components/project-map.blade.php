@props(['label', 'feed' => null])

@once
    @push('scripts')
        @vite('resources/js/project-map.js')
    @endpush
@endonce
<section class="project-map" aria-label="{{ $label }}" @if ($feed) data-map-feed="{{ $feed }}" @endif>
    <div class="gis-map-frame">
        <div class="gis-leaflet" data-gis-map role="region" aria-label="{{ $label }}"></div>
        <x-map-controls />
    </div>
    <div class="project-map-caption">
        <p data-map-status data-gis-preview-message role="status">{{ $feed ? 'Loading published pins…' : 'Enter coordinates to preview a pin.' }}</p>
    </div>
    @if ($feed)
        <ul class="project-map-sites" role="list" data-map-sites></ul>
        <noscript><p>Enable JavaScript to view the map and the published site list.</p></noscript>
    @endif
</section>
