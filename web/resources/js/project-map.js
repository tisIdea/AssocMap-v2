import L from 'leaflet';
import { addPin, connectPinEditor, coordinate, fitPins, makeMap } from './gis-map';
import '../css/project-map.css';
import '../css/public-map-app.css';
import { matchesSite } from './public-map-filters';
import { connectMyLocation } from './public-map-location';
import { connectCompass } from './public-map-compass';
import { connectDirections } from './public-map-directions';

function publicSite(feature) {
    if (feature?.geometry?.type !== 'Point' || !Array.isArray(feature.geometry.coordinates)) return null;
    const [longitude, latitude] = feature.geometry.coordinates;
    if (!Number.isFinite(longitude) || !Number.isFinite(latitude)) return null;
    const point = coordinate(latitude, longitude);
    const { name, project_name, barangay, municipality, association_id, association_name, membership_applications_open, species, farming_method } = feature.properties ?? {};
    if (!point || [name, project_name, barangay, municipality].some((value) => typeof value !== 'string')) return null;
    return {
        id: /^[1-9]\d*$/.test(String(feature.id)) ? String(feature.id) : null,
        point, name, project: project_name, location: barangay + ', ' + municipality, municipality,
        associationId: association_id, associationName: association_name, accepting: membership_applications_open === true,
        species: typeof species === 'string' ? species.trim() : '',
        farmingMethod: typeof farming_method === 'string' ? farming_method.trim() : '',
    };
}

async function setupGuestMap(element) {
    const compass = element.querySelector('[data-map-compass]');
    let vectorMap;
    if (compass && navigator.onLine && import.meta.env.VITE_MAPBOX_ACCESS_TOKEN) {
        try {
            const { makePublicMap } = await import('./public-map-renderer');
            vectorMap = await makePublicMap(element);
        } catch {
            // The existing Leaflet map provides the raster and offline fallback.
        }
    }
    const map = vectorMap ? null : makeMap(element);
    const resetBearing = vectorMap ? connectCompass(compass, vectorMap.compass, vectorMap.animate) : null;
    const layer = map ? L.layerGroup().addTo(map) : null;
    const routeLayer = map ? L.layerGroup().addTo(map) : null;
    const directions = connectDirections(element, vectorMap
        ? { show: vectorMap.showRoute, clear: vectorMap.clearRoute }
        : {
            show(geometry, padding, partial) {
                const line = L.geoJSON(geometry, { style: { color: '#125db2', weight: 5 } }).addTo(routeLayer);
                const bounds = line.getBounds();
                if (partial) {
                    const [longitude, latitude] = geometry.coordinates.at(-1);
                    const label = document.createElement('span');
                    label.textContent = `Route ends near ${partial.name}`;
                    L.circleMarker([latitude, longitude], { radius: 6, color: '#00274e', fillOpacity: 1 })
                        .bindTooltip(label, { permanent: true, direction: 'top' }).addTo(routeLayer);
                    bounds.extend([partial.site[1], partial.site[0]]);
                }
                map.fitBounds(bounds, {
                    paddingTopLeft: [padding.left, padding.top], paddingBottomRight: [padding.right, padding.bottom], maxZoom: 16,
                });
            },
            clear: () => routeLayer.clearLayers(),
        });
    const clearPins = vectorMap ? vectorMap.clearPins : () => layer.clearLayers();
    const fit = vectorMap ? vectorMap.fitPins : (points) => fitPins(map, points, map.options.zoomAnimation);
    const list = element.querySelector('[data-map-sites]');
    const status = element.querySelector('[data-map-status]');
    const controls = element.querySelector('[data-map-controls]');
    let points = [];
    // Ignore late responses after the visitor picks another site or closes the details.
    let selectedRequest = 0;
    let sites = [];
    let hasLoaded = false;
    let hasLocated = false;
    connectMyLocation(element, map, () => { hasLocated = true; }, vectorMap?.showLocation);
    const search = element.querySelector('[data-map-search]');
    const municipality = element.querySelector('[data-map-municipality]');
    const accepting = element.querySelector('[data-map-accepting]');
    const species = element.querySelector('[data-map-species]');
    const farmingMethod = element.querySelector('[data-map-farming-method]');
    const publishedFilters = [[municipality, 'municipality'], [species, 'species'], [farmingMethod, 'farmingMethod']];
    const body = element.querySelector('[data-map-panel-body]');
    const collapse = element.querySelector('[data-map-collapse]');
    const back = element.querySelector('[data-map-back]');
    const details = element.querySelector('[data-association-details]');
    const detailsPanel = element.querySelector('[data-map-details-panel]');
    let selectedMarker;
    let selectedControl;

    function setPanel(open) {
        body.hidden = !open;
        collapse.setAttribute('aria-expanded', String(open));
        const action = open ? 'Collapse' : 'Expand';
        collapse.setAttribute('aria-label', action);
        collapse.title = action;
    }

    function showResults(restoreFocus = false) {
        selectedRequest++;
        selectedMarker?.classList.remove('is-selected');
        selectedMarker = null;
        directions?.selectSite(null);
        detailsPanel.hidden = true;
        if (restoreFocus) (selectedControl?.isConnected ? selectedControl : search).focus();
    }

    async function showAssociation(site) {
        if (!details || !Number.isInteger(Number(site.associationId)) || !site.associationId) return;
        if (detailsPanel) {
            detailsPanel.hidden = false;
            back.focus({ preventScroll: true });
        }
        const request = ++selectedRequest;
        details.textContent = 'Loading association details…';
        try {
            const url = element.dataset.associationUrl.replace('__id__', encodeURIComponent(site.associationId));
            const response = await fetch(url, { cache: 'no-store', credentials: 'same-origin' });
            if (!response.ok) throw new Error('Association details unavailable');
            const html = await response.text();
            if (request === selectedRequest) details.innerHTML = html;
        } catch {
            if (request === selectedRequest) details.textContent = 'Association details could not be loaded. Select the location again to retry.';
        }
    }

    function show(site, pin, control) {
        selectedMarker?.classList.remove('is-selected');
        selectedMarker = pin;
        selectedMarker.classList.add('is-selected');
        selectedControl = control;
        directions?.selectSite(site);
        if (vectorMap) vectorMap.setView(site.point, 14);
        else map.setView(site.point, 14, { animate: map.options.zoomAnimation });
        status.textContent = 'Showing ' + site.name + ' in ' + site.location + '.';
        showAssociation(site);
    }

    function siteRow(site) {
        let pin;
        if (vectorMap) pin = vectorMap.addPin(site.point, site.name, (selected) => show(site, selected, selected));
        else {
            const marker = addPin(layer, site.point, { label: site.name, type: 'published', onSelect: () => show(site, pin, pin) });
            pin = marker.getElement();
        }
        const item = document.createElement('li');
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = site.associationName || site.name;
        button.addEventListener('click', () => show(site, pin, button));
        const detail = document.createElement('span');
        detail.textContent = site.name + ' · ' + site.project + ' · ' + site.location + (site.accepting ? ' · Accepting' : ' · Closed');
        item.append(button, detail);
        return item;
    }

    function renderSites() {
        // Use the same filtered records for the explorer and its map markers.
        clearPins();
        const filtered = search ? sites.filter((site) =>
            matchesSite(site, search.value, municipality.value, accepting.value, species?.value, farmingMethod?.value)
        ) : sites;
        points = filtered.map((site) => site.point);
        list.replaceChildren(...filtered.map(siteRow));
        status.textContent = filtered.length ? `${filtered.length} published locations · Region VII` : 'No sites found.';
    }

    if (search) {
        [search, municipality, accepting, species, farmingMethod].filter(Boolean).forEach((input) => input.addEventListener('input', () => {
            showResults();
            setPanel(true);
            input.closest('label').classList.toggle('is-active', Boolean(input.value));
            renderSites();
        }));
        back.addEventListener('click', () => showResults(true));
        collapse.addEventListener('click', () => setPanel(body.hidden));
        element.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && event.target.matches('[data-gis-map]')) {
                const [longitude, latitude] = vectorMap
                    ? vectorMap.centerPoint()
                    : [map.getCenter().wrap().lng, map.getCenter().lat];
                if (directions?.pickPoint(longitude, latitude)) event.preventDefault();
            }
            if (event.key !== 'Escape' || event.defaultPrevented) return;
            if (directions?.isOpen) directions.close(true);
            else if (!detailsPanel.hidden) showResults(true);
        });
        const mapClick = (longitude, latitude) => {
            if (directions?.pickPoint(longitude, latitude) || directions?.isOpen) return;
            if (!detailsPanel.hidden) showResults();
        };
        if (vectorMap) vectorMap.onClick(({ lngLat }) => mapClick(lngLat.wrap().lng, lngLat.lat));
        else map.on('click', ({ latlng }) => mapClick(map.wrapLatLng(latlng).lng, latlng.lat));
    }

    async function load() {
        const refresh = element.querySelector('[data-map-retry]');
        refresh.disabled = true;
        status.textContent = 'Loading published pins…';
        if (search) showResults();
        sites = [];
        clearPins();
        list.replaceChildren();
        points = [];
        try {
            const response = await fetch(element.dataset.mapFeed, { cache: 'no-store', credentials: 'omit' });
            if (!response.ok) throw new Error('Map feed unavailable');
            const { features } = await response.json();
            sites = features.map(publicSite).filter(Boolean);
            for (const [select, field] of publishedFilters) {
                if (!select) continue;
                const selected = select.value;
                // Unknown values stay under All and never create empty choices.
                const values = [...new Set(sites.map((site) => site[field]).filter(Boolean))].sort((a, b) => a.localeCompare(b));
                select.replaceChildren(select.options[0], ...values.map((name) => new Option(name, name)));
                select.value = values.includes(selected) ? selected : '';
                select.closest('label').classList.toggle('is-active', Boolean(select.value));
            }
            renderSites();
            if (!search || (!hasLoaded && !hasLocated)) fit(points);
            hasLoaded = true;
        } catch {
            status.textContent = 'Published sites could not be loaded. Use Refresh pins to try again.';
        } finally {
            refresh.disabled = false;
        }
    }

    controls.hidden = false;
    element.querySelector('[data-map-reset]').addEventListener('click', () => {
        resetBearing?.();
        fit(points);
    });
    element.querySelector('[data-map-retry]').addEventListener('click', load);
    window.addEventListener('pageshow', (event) => { if (event.persisted) load(); });
    load();
}

document.querySelectorAll('[data-pin-editor]').forEach((form) => {
    const map = makeMap(form.querySelector('.project-map'));
    connectPinEditor(map, form);
});
document.querySelectorAll('[data-map-feed]').forEach(setupGuestMap);

