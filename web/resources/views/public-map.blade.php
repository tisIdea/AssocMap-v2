@extends('layouts.public')

@section('title', 'Public Map · AssocMap')
@section('body-class', 'public-map-app')
@section('footer', '')
{{-- Keep the global preview badge from covering the floating map controls. --}}
@section('development-test-control', '')

@push('scripts')
    @vite('resources/js/project-map.js')
@endpush

@section('content')
    <section class="map-app-workspace project-map" aria-label="Region VII Public Map" data-map-feed="{{ route('public.project-sites') }}" data-association-url="{{ route('public.map.association', ['association' => '__id__']) }}">
        <div class="map-app-canvas gis-leaflet" data-gis-map role="region" aria-label="Published project locations"></div>
        <div class="map-app-toolbar">
            <label class="map-app-search"><span class="sr-only">Search associations, projects, or municipality</span><x-icon name="magnifying-glass" /><input data-map-search type="search" placeholder="Search associations, projects, municipality…"></label>
            <div class="map-app-filters" aria-label="Map filters">
                <label><x-icon name="map-pin-outline" /><span class="sr-only">Municipality</span><select data-map-municipality><option value="">All municipalities</option></select></label>
                <label><x-icon name="layers" /><span class="sr-only">Species</span><select data-map-species><option value="">All species</option></select></label>
                <label><x-icon name="building" /><span class="sr-only">Farming method</span><select data-map-farming-method><option value="">All farming methods</option></select></label>
                <label><x-icon name="check" /><span class="sr-only">Application availability</span><select data-map-accepting><option value="">All application statuses</option><option value="open">Accepting</option><option value="closed">Closed</option></select></label>
            </div>
        </div>
        <div class="map-app-explorer">
            <section class="map-app-panel" data-map-panel aria-label="Association explorer">
                <header>
                    <div><h1>Associations &amp; Sites</h1><p data-map-status role="status">Loading published locations…</p></div>
                    <button type="button" data-map-collapse aria-expanded="true" aria-controls="map-explorer-body" aria-label="Collapse" title="Collapse">
                        <x-icon name="chevron-down" />
                    </button>
                </header>
                <div id="map-explorer-body" class="map-app-panel-body" data-map-panel-body>
                    <ul class="project-map-sites" role="list" data-map-sites></ul>
                </div>
            </section>
            <section class="map-app-panel map-app-details" data-map-details-panel aria-label="Association details" hidden>
                <header>
                    <strong>Association details</strong>
                    <button type="button" data-map-back aria-label="Close details" title="Close details"><x-icon name="close" /></button>
                </header>
                <div class="map-app-panel-body">
                    <div class="map-directions-action">
                        <button type="button" data-route-open aria-controls="map-directions" aria-expanded="false">
                            <x-icon name="map-outline" /> How to get there
                        </button>
                    </div>
                    <div data-association-details aria-live="polite"></div>
                </div>
            </section>
        </div>
        <section id="map-directions" class="map-app-panel map-directions" data-route-panel
            data-route-url="{{ route('public.project-sites.route', ['site' => '__site__']) }}" aria-labelledby="map-directions-heading" hidden>
            <header>
                <h2 id="map-directions-heading">How to get there</h2>
                <button type="button" data-route-close aria-label="Close directions and return to site" title="Close directions">
                    <x-icon name="x-mark-outline" />
                </button>
            </header>
            <div class="map-app-panel-body map-directions-body">
                <form data-route-form class="grid gap-3">
                    @csrf
                    <dl class="map-directions-points">
                        <div>
                            <dt><x-icon name="map-pin-outline" /> Starting point</dt>
                            <dd data-route-start>Choose where to start</dd>
                        </div>
                        <div>
                            <dt><x-icon name="map-pin-outline" /> Destination</dt>
                            <dd data-route-destination></dd>
                        </div>
                    </dl>
                    <div class="grid grid-cols-2 gap-2">
                        <button type="button" data-route-gps>Use my location</button>
                        <button type="button" data-route-pick aria-pressed="false">Pick on map</button>
                    </div>
                    <fieldset class="map-directions-modes">
                        <legend>Travel mode</legend>
                        <div class="grid grid-cols-2 gap-2">
                            <label><input type="radio" name="mode" value="drive" checked> Drive</label>
                            <label><input type="radio" name="mode" value="walk"> Walk</label>
                        </div>
                    </fieldset>
                    <button type="submit" data-route-submit disabled>Show route</button>
                </form>
                <p data-route-status role="status"></p>
                <section data-route-result class="map-directions-result" aria-label="Route results" hidden>
                    <div data-route-partial hidden>
                        <p data-route-partial-note></p>
                        <a href="https://www.openstreetmap.org/copyright">© OpenStreetMap contributors</a>
                    </div>
                    <dl class="map-directions-metrics">
                        <div><dt>Estimated time</dt><dd data-route-duration></dd></div>
                        <div><dt>Distance</dt><dd data-route-distance></dd></div>
                    </dl>
                    <details open>
                        <summary>Turn-by-turn directions</summary>
                        <ol data-route-steps></ol>
                    </details>
                    <button type="button" data-route-clear>Clear route</button>
                </section>
            </div>
        </section>
        <div class="map-app-layers">
            <button type="button" class="map-layer-trigger" data-layer-toggle aria-controls="public-map-layers" aria-expanded="false">
                <x-icon name="layers" /><span data-layer-label>Satellite</span>
            </button>
            <div id="public-map-layers" class="map-layer-options" role="group" aria-label="Basemaps" hidden>
                @foreach (['street' => 'Street map', 'detailed' => 'Styled streets', 'satellite' => 'Satellite', 'terrain' => 'Terrain'] as $layer => $label)
                    <button type="button" data-map-layer="{{ $layer }}" aria-pressed="false" @if ($layer === 'terrain') hidden @endif>
                        <span class="map-layer-preview map-layer-preview-{{ $layer }}" aria-hidden="true"></span>{{ $label }}
                    </button>
                @endforeach
            </div>
            <p data-gis-basemap-status role="status"></p>
        </div>
        <div class="map-app-controls" data-map-controls hidden>
            <div class="map-control-group" data-map-tilt-control hidden>
                <button type="button" aria-label="3D view" aria-pressed="false" title="Toggle 3D view">3D</button>
            </div>
            <div class="map-compass justify-self-center" data-map-compass role="group" aria-label="Map compass" hidden>
                <button type="button" data-compass-counterclockwise aria-label="Rotate counterclockwise" title="Rotate counterclockwise">↶</button>
                <span data-compass-needle aria-hidden="true">N</span>
                <button type="button" data-compass-clockwise aria-label="Rotate clockwise" title="Rotate clockwise">↷</button>
            </div>
            <div class="map-control-group">
                <button type="button" data-map-locate aria-label="My location" title="My location"><x-icon name="map-pin-outline" /></button>
            </div>
            <p class="map-location-status" data-location-status role="status"></p>
            <div class="map-control-group" role="group" aria-label="Map view">
                <button type="button" data-map-retry aria-label="Refresh pins" title="Refresh pins">↻</button>
                <button type="button" data-map-reset aria-label="Reset map" title="Reset map"><x-icon name="map-outline" /></button>
            </div>
            <div class="map-control-group" role="group" aria-label="Map zoom">
                <button type="button" data-zoom-in aria-label="Zoom in" title="Zoom in"><x-icon name="plus" /></button>
                <button type="button" data-zoom-out aria-label="Zoom out" title="Zoom out"><x-icon name="minus" /></button>
            </div>
            <div class="map-control-group map-credits">
                <button type="button" data-map-credits-toggle aria-expanded="false" aria-controls="map-provider-credits" title="Map credits">
                    <x-icon name="info" /><span class="sr-only">Map credits</span>
                </button>
                <div id="map-provider-credits" class="map-credits-source" data-map-credits></div>
            </div>
        </div>
        <noscript>Enable JavaScript to view published project locations.</noscript>
    </section>
@endsection
