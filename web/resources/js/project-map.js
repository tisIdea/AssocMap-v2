import L from 'leaflet';
import { addPin, connectPinEditor, coordinate, fitPins, makeMap } from './gis-map';
import { matchesSite } from './public-map-filters';
import { connectExplorer } from './map-explorer';
import '../css/project-map.css';
import '../css/public-map-app.css';

const uuid = /^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i;
const isUuid = value => typeof value === 'string' && uuid.test(value);

function publicSite(feature) {
    if (feature?.geometry?.type !== 'Point' || !Array.isArray(feature.geometry.coordinates) || !isUuid(feature.id)) return null;
    const [longitude, latitude] = feature.geometry.coordinates;
    if (!Number.isFinite(longitude) || !Number.isFinite(latitude)) return null;
    const point = coordinate(latitude, longitude);
    const { name, project_name, project_id, barangay, municipality, municipality_id, association_id, association_name, membership_applications_open, species, farming_method } = feature.properties ?? {};
    if (!point || !isUuid(project_id) || !isUuid(association_id) || !Number.isSafeInteger(municipality_id)) return null;
    if ([name, project_name, barangay, municipality, association_name].some(value => typeof value !== 'string')) return null;
    return { id: feature.id, point, name, project: feature.properties.status === 'Completed' ? project_name + ' · Completed' : project_name, location: barangay + ', ' + municipality, municipality,
        species: typeof species === 'string' ? species.trim() : '',
        farmingMethod: typeof farming_method === 'string' ? farming_method.trim() : '',
        municipalityId: municipality_id, associationId: association_id, associationName: association_name, accepting: membership_applications_open === true };
}

function setupGuestMap(element) {
    const map = makeMap(element);
    const layer = L.layerGroup().addTo(map);
    const list = element.querySelector('[data-map-sites]');
    const status = element.querySelector('[data-map-status]');
    const search = element.querySelector('[data-map-search]');
    const municipality = element.querySelector('[data-map-municipality]');
    const species = element.querySelector('[data-map-species]');
    const farmingMethod = element.querySelector('[data-map-farming-method]');
    const accepting = element.querySelector('[data-map-accepting]');
    const body = element.querySelector('[data-map-panel-body]');
    const collapse = element.querySelector('[data-map-collapse]');
    const back = element.querySelector('[data-map-back]');
    const details = element.querySelector('[data-association-details]');
    const refresh = element.querySelector('[data-map-retry]');
    let sites = [];
    let points = [];
    let selectedRequest = 0;
    let selectedMarker;
    let selectedControl;
    let hasLocated = false;
    const explorer = connectExplorer(element, map, () => fitResults(), () => { hasLocated = true; });

    function fitResults() {
        const mobile = matchMedia('(max-width: 640px)').matches;
        const options = mobile ? { paddingTopLeft: [24, 88], paddingBottomRight: [24, Math.round(map.getSize().y * .38)] }
            : { paddingTopLeft: [388, 74], paddingBottomRight: [64, 64] };
        fitPins(map, points, options);
    }

    function setPanel(open) {
        body.hidden = !open;
        collapse.setAttribute('aria-expanded', String(open));
        collapse.textContent = open ? 'Collapse' : 'Expand';
    }

    function showResults(restoreFocus = false) {
        explorer.select(null);
        selectedRequest++;
        selectedMarker?.classList.remove('is-selected');
        selectedMarker = null;
        details.hidden = true;
        details.replaceChildren();
        back.hidden = true;
        list.hidden = false;
        if (restoreFocus) (selectedControl?.isConnected ? selectedControl : search).focus();
    }

    async function showAssociation(site) {
        details.hidden = false;
        list.hidden = true;
        back.hidden = false;
        setPanel(true);
        back.focus({ preventScroll: true });
        const request = ++selectedRequest;
        details.textContent = 'Loading association details…';
        try {
            const url = element.dataset.associationUrl.replace('__id__', encodeURIComponent(site.associationId)).replace('__site__', encodeURIComponent(site.id));
            const response = await fetch(url, { cache: 'no-store', credentials: 'same-origin' });
            if (!response.ok) throw new Error('Association unavailable');
            const html = await response.text();
            // The same-origin Blade response escapes public fields and includes the application form token.
            if (request === selectedRequest) details.innerHTML = html;
        } catch {
            if (request === selectedRequest) details.textContent = 'Association details are unavailable. Refresh the pins or return to the results.';
        }
    }

    function show(site, marker, control) {
        selectedMarker?.classList.remove('is-selected');
        selectedMarker = marker.getElement();
        selectedMarker.classList.add('is-selected');
        selectedControl = control;
        explorer.select(site);
        map.setView(site.point, 14, { animate: false });
        if (matchMedia('(max-width: 640px)').matches) map.panBy([0, map.getSize().y * .11], { animate: false });
        status.textContent = 'Showing ' + site.name + ' in ' + site.location + '.';
        showAssociation(site);
        body.scrollTop = 0;
    }

    function siteRow(site) {
        const marker = addPin(layer, site.point, { label: site.name, type: 'published', onSelect: () => show(site, marker, marker.getElement()) });
        const item = document.createElement('li');
        item.dataset.siteId = site.id;
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = site.associationName;
        button.setAttribute('aria-label', site.associationName + ': ' + site.name);
        button.addEventListener('click', () => show(site, marker, button));
        const detail = document.createElement('span');
        detail.textContent = site.name + ' · ' + [site.project, site.species, site.farmingMethod, site.location].filter(Boolean).join(' · ') + (site.accepting ? ' · Accepting applications' : ' · Applications closed');
        item.append(button, detail);
        return item;
    }

    function renderSites() {
        layer.clearLayers();
        const filtered = sites.filter(site => matchesSite(site, search.value, municipality.value, accepting.value, species.value, farmingMethod.value));
        points = filtered.map(site => site.point);
        list.replaceChildren(...filtered.map(siteRow));
        status.textContent = filtered.length
            ? filtered.length + (filtered.length === 1 ? ' published location' : ' published locations')
            : 'No matching published locations.';
    }

    [search, municipality, accepting, species, farmingMethod].forEach(input => input.addEventListener('input', () => {
        showResults();
        setPanel(true);
        input.closest('label').classList.toggle('is-active', Boolean(input.value));
        renderSites();
        fitResults();
    }));
    back.addEventListener('click', () => showResults(true));
    collapse.addEventListener('click', () => setPanel(body.hidden));
    body.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !event.target.closest('dialog') && !back.hidden) showResults(true);
    });
    map.on('click', () => { if (!back.hidden && !explorer.isRouting()) showResults(); });

    async function load() {
        if (refresh.disabled) return;
        refresh.disabled = true;
        showResults();
        status.textContent = 'Loading published pins…';
        sites = [];
        layer.clearLayers();
        list.replaceChildren();
        points = [];
        try {
            const response = await fetch(element.dataset.mapFeed, { cache: 'no-store', credentials: 'omit', headers: { Accept: 'application/geo+json' } });
            if (!response.ok) throw new Error('Map feed unavailable');
            const { features } = await response.json();
            sites = features.map(publicSite).filter(Boolean);
            const selected = municipality.value;
            const areas = new Map(sites.map(site => [site.municipalityId, site.municipality]));
            const options = [...areas].sort(([, a], [, b]) => a.localeCompare(b)).map(([id, name]) => new Option(name, String(id)));
            municipality.replaceChildren(new Option('All municipalities', ''), ...options);
            if (options.some(option => option.value === selected)) municipality.value = selected;
            municipality.closest('label').classList.toggle('is-active', Boolean(municipality.value));
            for (const [select, field] of [[species, 'species'], [farmingMethod, 'farmingMethod']]) {
                const previous = select.value;
                const values = [...new Set(sites.map(site => site[field]).filter(Boolean))].sort((a, b) => a.localeCompare(b));
                select.replaceChildren(select.options[0], ...values.map(name => new Option(name, name)));
                select.value = values.includes(previous) ? previous : '';
                select.closest('label').classList.toggle('is-active', Boolean(select.value));
            }
            renderSites();
            if (!hasLocated) fitResults();
        } catch {
            status.textContent = 'Published sites could not be loaded. Use Refresh pins to try again.';
        } finally {
            refresh.disabled = false;
        }
    }

    refresh.addEventListener('click', load);
    window.addEventListener('pageshow', event => { if (event.persisted) load(); });
    load();
}

document.querySelectorAll('[data-pin-editor]').forEach(form => {
    const root = form.querySelector('.project-map');
    const map = makeMap(root);
    connectExplorer(root, map, () => fitPins(map, []));
    connectPinEditor(map, form);
});
document.querySelectorAll('[data-map-feed][data-association-url]').forEach(setupGuestMap);
