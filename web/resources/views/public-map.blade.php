@extends('layouts.public')

@section('title', 'Public Map · AssocMap')
@section('body-class', 'public-map-app')
@section('footer', '')
{{-- Keep the global preview badge from covering the floating map controls. --}}
@section('development-test-control', '')

@php
    $token = config('services.mapbox.public_token');
    $publicToken = is_string($token) && preg_match('/\Apk\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/', $token) ? $token : '';
@endphp

@push('scripts')
    @vite('resources/js/project-map.js')
@endpush

@section('content')
    <section class="map-app-workspace project-map" aria-label="Region VII Public Map" data-mapbox-token="{{ $publicToken }}" data-map-feed="{{ route('public.project-sites') }}" data-association-url="{{ route('public.map.association', ['association' => '__id__']) }}">
        <div class="map-app-canvas gis-leaflet" data-gis-map role="region" aria-label="Published project locations"></div>
        <div class="map-app-toolbar">
            <label class="map-app-search"><span class="sr-only">Search associations, projects, or municipality</span><x-icon name="magnifying-glass" /><input data-map-search type="search" placeholder="Search associations or projects"></label>
            <div class="map-app-filters" aria-label="Map filters">
                <label><x-icon name="map-pin-outline" /><span class="sr-only">Municipality</span><select data-map-municipality><option value="">All municipalities</option></select></label>
                <label><x-icon name="check" /><span class="sr-only">Application availability</span><select data-map-accepting><option value="">All application statuses</option><option value="open">Accepting</option><option value="closed">Closed</option></select></label>
            </div>
        </div>
        <div class="map-app-explorer">
            <section class="map-app-panel" data-map-panel aria-label="Association explorer">
                <header><div><h1>Published project sites</h1><p data-map-status role="status">Loading published locations…</p></div><button type="button" data-map-collapse aria-expanded="true">Collapse</button></header>
                <div class="map-app-panel-body" data-map-panel-body>
                    <button type="button" data-map-back hidden>Back to results</button>
                    <div data-association-details aria-live="polite" hidden></div>
                    <ul class="project-map-sites" role="list" data-map-sites></ul>
                </div>
            </section>
        </div>
        <div class="map-app-layers">
            <button type="button" class="map-layer-trigger" data-layer-toggle aria-controls="public-map-layers" aria-expanded="false">
                <x-icon name="layers" /><span data-layer-label>Coastline</span>
            </button>
            <div id="public-map-layers" class="map-layer-options" role="group" aria-label="Basemaps" hidden>
                @foreach (['coastline' => 'Coastline', 'street' => 'Street map', 'detailed' => 'Mapbox streets', 'satellite' => 'Satellite'] as $layer => $label)
                    <button type="button" data-map-layer="{{ $layer }}" aria-pressed="false" @if(in_array($layer, ['detailed', 'satellite'], true) && $publicToken === '') disabled title="A public Mapbox token is unavailable" @endif>
                        <span class="map-layer-preview map-layer-preview-{{ $layer }}" aria-hidden="true"></span>{{ $label }}
                    </button>
                @endforeach
            </div>
            <p data-gis-basemap-status role="status"></p>
        </div>
        <div class="map-app-controls" data-map-controls hidden>
            <div class="map-control-group">
                <button type="button" data-map-locate aria-label="My location" title="My location"><x-icon name="map-pin-outline" /></button>
            </div>
            <p class="map-location-status" data-location-status role="status"></p>
            <div class="map-control-group" role="group" aria-label="Map view">
                <button type="button" data-map-retry aria-label="Refresh pins" title="Refresh pins"><x-icon name="refresh-cw" /></button>
                <button type="button" data-map-reset aria-label="Reset map" title="Reset map"><x-icon name="map" /></button>
            </div>
            <div class="map-control-group" role="group" aria-label="Map zoom">
                <button type="button" data-zoom-in aria-label="Zoom in" title="Zoom in"><x-icon name="plus" /></button>
                <button type="button" data-zoom-out aria-label="Zoom out" title="Zoom out"><x-icon name="minus" /></button>
            </div>
        </div>
        <noscript>Enable JavaScript to view published project locations.</noscript>
    </section>
@endsection
