import L from 'leaflet';
import { addPin, connectPinEditor, coordinate, fitPins, makeMap } from './gis-map';
import '../css/project-map.css';
import '../css/public-map-app.css';
import { matchesSite } from './public-map-filters';
import { connectMyLocation } from './public-map-location';
import { streetLevelUrl } from './street-level-imagery';

function publicSite(feature) {
    if (feature?.geometry?.type !== 'Point' || !Array.isArray(feature.geometry.coordinates)) return null;
    const [longitude, latitude] = feature.geometry.coordinates;
    if (!Number.isFinite(longitude) || !Number.isFinite(latitude)) return null;
    const point = coordinate(latitude, longitude);
    const { name, project_name, barangay, municipality, association_id, association_name, membership_applications_open } = feature.properties ?? {};
    if (!point || [name, project_name, barangay, municipality].some((value) => typeof value !== 'string')) return null;
    return { point, name, project: project_name, location: barangay + ', ' + municipality, municipality, associationId: association_id, associationName: association_name, accepting: membership_applications_open === true };
}

function setupGuestMap(element) {
    const map = makeMap(element);
    const layer = L.layerGroup().addTo(map);
    const list = element.querySelector('[data-map-sites]');
    const status = element.querySelector('[data-map-status]');
    const controls = element.querySelector('[data-map-controls]');
    let points = [];
    // Ignore late responses after the visitor picks another site or closes the details.
    let selectedRequest = 0;
    let sites = [];
    let hasLoaded = false;
    let hasLocated = false;
    connectMyLocation(element, map, () => { hasLocated = true; });
    const search = element.querySelector('[data-map-search]');
    const municipality = element.querySelector('[data-map-municipality]');
    const accepting = element.querySelector('[data-map-accepting]');
    const body = element.querySelector('[data-map-panel-body]');
    const collapse = element.querySelector('[data-map-collapse]');
    const back = element.querySelector('[data-map-back]');
    const details = element.querySelector('[data-association-details]');
    const streetView = element.querySelector('[data-street-level-imagery]');
    const streetLink = streetView?.querySelector('a');
    let selectedMarker;
    let selectedControl;

    function setPanel(open) {
        body.hidden = !open;
        collapse.setAttribute('aria-expanded', String(open));
        collapse.textContent = open ? 'Collapse' : 'Expand';
    }

    function showStreetView(site) {
        if (!streetLink) return;
        // Send only the selected public pin to the viewer, never the visitor's GPS position.
        const url = streetLevelUrl(site?.point);
        streetView.hidden = !url;
        if (url) streetLink.href = url;
        else streetLink.removeAttribute('href');
    }

    function showResults(restoreFocus = false) {
        selectedRequest++;
        selectedMarker?.classList.remove('is-selected');
        selectedMarker = null;
        details.hidden = true;
        back.hidden = true;
        list.hidden = false;
        showStreetView();
        if (restoreFocus) (selectedControl?.isConnected ? selectedControl : search).focus();
    }

    async function showAssociation(site) {
        if (!details || !Number.isInteger(Number(site.associationId)) || !site.associationId) return;
        details.hidden = false;
        if (search) {
            list.hidden = true;
            back.hidden = false;
            setPanel(true);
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

    function show(site, marker, control) {
        selectedMarker?.classList.remove('is-selected');
        selectedMarker = marker.getElement();
        selectedMarker.classList.add('is-selected');
        selectedControl = control;
        map.setView(site.point, 14, { animate: false });
        status.textContent = 'Showing ' + site.name + ' in ' + site.location + '.';
        showStreetView(site);
        showAssociation(site);
    }

    function siteRow(site) {
        const marker = addPin(layer, site.point, { label: site.name, type: 'published', onSelect: () => show(site, marker, marker.getElement()) });
        const item = document.createElement('li');
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = site.associationName || site.name;
        button.addEventListener('click', () => show(site, marker, button));
        const detail = document.createElement('span');
        detail.textContent = site.name + ' · ' + site.project + ' · ' + site.location + (site.accepting ? ' · Accepting' : ' · Closed');
        item.append(button, detail);
        return item;
    }

    function renderSites() {
        // Use the same filtered records for the explorer and its map markers.
        layer.clearLayers();
        const filtered = search ? sites.filter((site) => matchesSite(site, search.value, municipality.value, accepting.value)) : sites;
        points = filtered.map((site) => site.point);
        list.replaceChildren(...filtered.map(siteRow));
        status.textContent = filtered.length ? `${filtered.length} published locations · Region VII` : 'No matching published locations.';
    }

    if (search) {
        [search, municipality, accepting].forEach((input) => input.addEventListener('input', () => {
            showResults();
            setPanel(true);
            input.closest('label').classList.toggle('is-active', Boolean(input.value));
            renderSites();
        }));
        back.addEventListener('click', () => showResults(true));
        collapse.addEventListener('click', () => setPanel(body.hidden));
        body.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !back.hidden) showResults(true);
        });
        map.on('click', () => { if (!back.hidden) showResults(); });
    }

    async function load() {
        const refresh = element.querySelector('[data-map-retry]');
        refresh.disabled = true;
        status.textContent = 'Loading published pins…';
        if (search) showResults();
        sites = [];
        layer.clearLayers();
        list.replaceChildren();
        points = [];
        try {
            const response = await fetch(element.dataset.mapFeed, { cache: 'no-store', credentials: 'omit' });
            if (!response.ok) throw new Error('Map feed unavailable');
            const { features } = await response.json();
            sites = features.map(publicSite).filter(Boolean);
            if (municipality) {
                const selected = municipality.value;
                municipality.replaceChildren(new Option('All municipalities', ''), ...[...new Set(sites.map((site) => site.municipality))].sort().map((name) => new Option(name, name)));
                if ([...municipality.options].some((option) => option.value === selected)) municipality.value = selected;
                municipality.closest('label').classList.toggle('is-active', Boolean(municipality.value));
            }
            renderSites();
            if (!search || (!hasLoaded && !hasLocated)) fitPins(map, points);
            hasLoaded = true;
        } catch {
            status.textContent = 'Published sites could not be loaded. Use Refresh pins to try again.';
        } finally {
            refresh.disabled = false;
        }
    }

    controls.hidden = false;
    element.querySelector('[data-map-reset]').addEventListener('click', () => fitPins(map, points));
    element.querySelector('[data-map-retry]').addEventListener('click', load);
    window.addEventListener('pageshow', (event) => { if (event.persisted) load(); });
    load();
}

document.querySelectorAll('[data-pin-editor]').forEach((form) => {
    const map = makeMap(form.querySelector('.project-map'));
    connectPinEditor(map, form);
});
document.querySelectorAll('[data-map-feed]').forEach(setupGuestMap);

