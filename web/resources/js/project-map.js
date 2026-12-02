import L from 'leaflet';
import { addPin, connectPinEditor, coordinate, fitPins, makeMap } from './gis-map';
import '../css/project-map.css';

function publicSite(feature) {
    if (feature.geometry?.type !== 'Point') return null;
    const [longitude, latitude] = feature.geometry.coordinates ?? [];
    const point = coordinate(latitude, longitude);
    const { name, project_name, barangay, municipality } = feature.properties ?? {};
    if (!point || [name, project_name, barangay, municipality].some((value) => typeof value !== 'string')) return null;
    return { point, name, project: project_name, location: barangay + ', ' + municipality };
}

function setupGuestMap(element) {
    const map = makeMap(element);
    const layer = L.layerGroup().addTo(map);
    const list = element.querySelector('[data-map-sites]');
    const status = element.querySelector('[data-map-status]');
    const controls = element.querySelector('[data-map-controls]');
    let points = [];

    function show(site) {
        map.setView(site.point, 14, { animate: false });
        status.textContent = 'Showing ' + site.name + ' in ' + site.location + '.';
    }

    function siteRow(site) {
        addPin(layer, site.point, { label: site.name, type: 'published', onSelect: () => show(site) });
        const item = document.createElement('li');
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = site.name;
        button.addEventListener('click', () => show(site));
        const detail = document.createElement('span');
        detail.textContent = site.project + ' · ' + site.location;
        item.append(button, detail);
        return item;
    }

    async function load() {
        const refresh = element.querySelector('[data-map-retry]');
        refresh.disabled = true;
        status.textContent = 'Loading published pins…';
        layer.clearLayers();
        list.replaceChildren();
        points = [];
        try {
            const response = await fetch(element.dataset.mapFeed, { cache: 'no-store', credentials: 'omit' });
            if (!response.ok) throw new Error('Map feed unavailable');
            const { features } = await response.json();
            const sites = features.map(publicSite).filter(Boolean);
            points = sites.map((site) => site.point);
            list.replaceChildren(...sites.map(siteRow));
            fitPins(map, points);
            status.textContent = sites.length
                ? 'Published locations: ' + sites.length + '. Select a site to locate its pin.'
                : 'No project sites are published.';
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

