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
    <section class="map-app-workspace project-map" aria-label="Region VII Public Map" data-map-feed="{{ route('public.project-sites') }}" data-association-url="{{ route('public.map.site', ['association' => '__id__', 'site' => '__site__']) }}">
        <div class="map-app-canvas gis-leaflet" data-gis-map role="region" aria-label="Published project locations"></div>
        <div class="map-app-toolbar">
            <label class="map-app-search"><span class="sr-only">Search associations, projects, or municipality</span><x-icon name="magnifying-glass" /><input data-map-search type="search" placeholder="Search associations or projects"></label>
            <div class="map-app-filters" aria-label="Map filters">
                <label><x-icon name="map-pin-outline" /><span class="sr-only">Municipality</span><select data-map-municipality><option value="">All municipalities</option></select></label>
                <label><x-icon name="layers" /><span class="sr-only">Species or commodity</span><select data-map-species><option value="">All commodities</option></select></label>
                <label><x-icon name="building" /><span class="sr-only">Farming method</span><select data-map-farming-method><option value="">All farming methods</option></select></label>
                <label><x-icon name="check" /><span class="sr-only">Application availability</span><select data-map-accepting><option value="">All application statuses</option><option value="open">Accepting</option><option value="closed">Closed</option></select></label>
            </div>
        </div>
        <div class="map-app-explorer">
            <section class="map-app-panel" data-map-panel aria-label="Association explorer">
                <header><div><h1>Published project sites</h1><p data-map-status role="status">Loading published locations…</p></div><button type="button" data-map-collapse aria-expanded="true">Collapse</button></header>
                <div class="map-app-panel-body" data-map-panel-body>
                    <button type="button" data-map-back hidden>Back to results</button>
                    <x-map-directions-button />
                    <div data-association-details aria-live="polite" hidden></div>
                    <ul class="project-map-sites" role="list" data-map-sites></ul>
                </div>
            </section>
        </div>
        <x-map-directions route-name="public.project-sites.route" />
        <x-map-controls :guest="true" />
        <noscript>Enable JavaScript to view published project locations.</noscript>
    </section>
@endsection
