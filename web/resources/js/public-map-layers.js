import L from 'leaflet';
import { mapboxTileUrl } from './mapbox-tiles';

export function connectPublicLayers(root, map) {
    const toggle = root.querySelector('[data-layer-toggle]');
    const options = root.querySelector('#public-map-layers');
    const label = root.querySelector('[data-layer-label]');
    const status = root.querySelector('[data-gis-basemap-status]');
    const buttons = [...options.querySelectorAll('[data-map-layer]')];
    const street = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19, attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>',
    });
    const token = root.querySelector('[data-mapbox-token]').dataset.mapboxToken;
    function mapbox(style, satellite = false) {
        const url = mapboxTileUrl(token, style, { highDensity: satellite && L.Browser.retina });
        return url ? L.tileLayer(url, {
            ...(satellite && { tileSize: 512, zoomOffset: -1, minNativeZoom: 1 }),
            maxZoom: 19,
            attribution: '© <a href="https://www.mapbox.com/about/maps/">Mapbox</a> © <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        }) : null;
    }
    const layers = { street, detailed: mapbox('streets-v12'), satellite: mapbox('satellite-streets-v12', true) };
    let active = 'coastline';
    let wait;

    function selectLayer(key, message = '') {
        clearTimeout(wait);
        layers[active]?.remove();
        active = key;
        for (const button of buttons) button.setAttribute('aria-pressed', String(button.dataset.mapLayer === key));
        label.textContent = buttons.find(button => button.dataset.mapLayer === key).textContent.trim();
        status.textContent = message;
        layers[key]?.addTo(map);
    }

    function fallback(key) {
        if (active === key) selectLayer('coastline', 'Map tiles unavailable. Showing the coastline.');
    }

    for (const [key, layer] of Object.entries(layers)) {
        if (!layer) continue;
        let loaded = false;
        layer.on('loading', () => {
            if (active !== key) return;
            status.textContent = 'Loading map tiles…';
            loaded = false;
            clearTimeout(wait);
            wait = setTimeout(() => fallback(key), 8000);
        }).on('tileload', () => {
            if (active !== key) return;
            status.textContent = '';
            loaded = true;
            clearTimeout(wait);
        }).on('load', () => {
            // Leaflet still accesses the active layer after its load handler returns.
            if (!loaded) queueMicrotask(() => fallback(key));
        });
    }

    function showOptions(open) {
        options.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
    }
    toggle.addEventListener('click', () => showOptions(options.hidden));
    for (const button of buttons) {
        button.addEventListener('click', () => {
            const key = button.dataset.mapLayer;
            if (key === 'coastline' || layers[key]) selectLayer(key);
            showOptions(false);
            toggle.focus();
        });
    }
    document.addEventListener('pointerdown', event => {
        if (!toggle.parentElement.contains(event.target)) showOptions(false);
    });
    root.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || options.hidden) return;
        event.preventDefault();
        showOptions(false);
        toggle.focus();
    });
    root.querySelector('[data-zoom-in]').addEventListener('click', () => map.zoomIn());
    root.querySelector('[data-zoom-out]').addEventListener('click', () => map.zoomOut());
    selectLayer(root.matches('[data-gis-workspace]') ? 'street' : 'coastline');

    return () => selectLayer('coastline');
}
