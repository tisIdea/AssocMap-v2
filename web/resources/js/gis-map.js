import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import '../css/gis-map.css';
import { mapboxTileUrl } from './mapbox-tiles';

const cebu = [10.32, 123.8];

export function coordinate(latitude, longitude) {
    const lat = boundedCoordinate(latitude, 90);
    const lng = boundedCoordinate(longitude, 180);
    return lat === null || lng === null ? null : L.latLng(lat, lng);
}

function boundedCoordinate(value, limit) {
    if (value === '' || value == null) return null;
    const number = Number(value);
    return Number.isFinite(number) && Math.abs(number) <= limit ? number : null;
}

export function makeMap(root) {
    const element = root.querySelector('[data-gis-map]');
    const layerToggle = root.querySelector('[data-layer-toggle]');
    const animate = Boolean(layerToggle) && !matchMedia('(prefers-reduced-motion: reduce)').matches;
    const map = L.map(element, {
        scrollWheelZoom: Boolean(layerToggle),
        zoomControl: !layerToggle,
        maxZoom: 19,
        fadeAnimation: animate,
        zoomAnimation: animate,
        markerZoomAnimation: animate,
    }).setView(cebu, 9);

    const credits = root.querySelector('[data-map-credits]');
    if (credits) {
        // Move the live control so credits still follow the active layers and fallbacks.
        map.attributionControl.setPrefix(false);
        credits.append(map.attributionControl.getContainer());

        const toggle = root.querySelector('[data-map-credits-toggle]');
        toggle.addEventListener('click', () => {
            const expanded = toggle.getAttribute('aria-expanded') === 'true';
            toggle.setAttribute('aria-expanded', String(!expanded));
        });
    }

    const status = root.querySelector('[data-gis-basemap-status]');
    const street = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>',
    });
    const token = import.meta.env.VITE_MAPBOX_ACCESS_TOKEN;
    const mapboxLayer = (style) => {
        const satellite = style === 'satellite-streets-v12';
        const url = mapboxTileUrl(token, style, { highDensity: satellite && L.Browser.retina });
        return url && L.tileLayer(url, {
            // A 512 px Mapbox tile covers the same area as four 256 px tiles one zoom level higher.
            ...(satellite && { tileSize: 512, zoomOffset: -1, minNativeZoom: 1 }),
            maxZoom: 19,
            attribution: '© <a href="https://www.mapbox.com/about/maps/">Mapbox</a> © <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> <a href="https://www.mapbox.com/map-feedback/">Improve this map</a>',
        });
    };
    const layers = { street, detailed: mapboxLayer('streets-v12'), satellite: mapboxLayer('satellite-streets-v12') };
    const inputs = {
        street: root.querySelector('[data-gis-streets]'),
        detailed: root.querySelector('[data-gis-mapbox]'),
        satellite: root.querySelector('[data-gis-satellite]'),
    };
    const buttons = [...root.querySelectorAll('[data-map-layer]')];
    let active;
    let coastline;
    let tileWait;
    let outgoing;
    let fadeWait;

    function setLayer(key, message = '') {
        if (key === active && key) {
            status.textContent = message;
            return;
        }
        clearTimeout(tileWait);
        clearTimeout(fadeWait);
        if (outgoing && (outgoing === key || !key || fadeWait != null)) {
            layers[outgoing].remove();
            outgoing = undefined;
        }
        fadeWait = undefined;
        if (active) {
            if (animate && key && !outgoing) outgoing = active;
            else layers[active].remove();
        }
        active = key;
        status.textContent = message;
        for (const [name, input] of Object.entries(inputs)) {
            if (input) input.checked = name === key;
        }
        for (const button of buttons) {
            button.setAttribute('aria-pressed', String(button.dataset.mapLayer === key));
        }
        if (layerToggle) {
            root.querySelector('[data-layer-label]').textContent =
                buttons.find((button) => button.dataset.mapLayer === key)?.textContent.trim() ?? 'Coastline';
        }
        if (key) {
            layers[key].addTo(map);
            // A stalled connection may never deliver a tile error while the user is waiting.
            tileWait = setTimeout(() => fallBack(key), 8000);
        } else coastline?.addTo(map);
    }

    function fallBack(key) {
        if (active !== key) return;
        const fallback = layerToggle && key !== 'street' && navigator.onLine ? 'street' : null;
        setLayer(fallback, fallback ? 'Map style unavailable. Showing the street map.' : 'Map tiles unavailable. Showing the coastline.');
    }

    function selectLayer(key) {
        if (!layers[key]) {
            if (active) setLayer(active, 'This map style is unavailable.');
            else setLayer(layerToggle && navigator.onLine ? 'street' : null, 'This map style is unavailable.');
            return;
        }
        if (key !== active) setLayer(key);
    }

    for (const [key, layer] of Object.entries(layers)) {
        // Wait for the tile batch. One missing tile should not discard an otherwise usable map.
        let loaded = false;
        layer?.on('loading', () => { loaded = false; });
        layer?.on('tileload', () => {
            if (active !== key) return;
            if (!loaded && outgoing && fadeWait === undefined) {
                // Leaflet fades each new tile over the old style before we remove it.
                const fadingLayer = outgoing;
                fadeWait = setTimeout(() => {
                    if (outgoing !== fadingLayer) return;
                    layers[fadingLayer].remove();
                    outgoing = undefined;
                    fadeWait = undefined;
                }, 220);
            }
            loaded = true;
            clearTimeout(tileWait);
            coastline?.remove();
        });
        layer?.on('load', () => {
            if (!loaded) fallBack(key);
        });
        inputs[key]?.addEventListener('change', (event) => {
            if (event.target.checked) selectLayer(key);
            else if (active === key) setLayer(null);
        });
    }

    // Keep the coastline underneath online tiles until imagery actually arrives.
    import('./philippines-coastline.json').then(({ default: land }) => {
        coastline = L.geoJSON({ type: 'MultiPolygon', coordinates: land.map((ring) => [ring]) }, {
            interactive: false,
            pane: 'tilePane',
            style: { color: '#819779', fillColor: '#dce6d3', fillOpacity: 1, weight: 1 },
            attribution: 'Coastline: <a href="https://www.naturalearthdata.com/">Natural Earth</a>',
        });
        if (!active || layers[active].isLoading()) coastline.addTo(map);
    }).catch(() => {
        if (!active) status.textContent = 'Coastline unavailable. You can still use the location list.';
    });

    if (layerToggle) {
        const options = root.querySelector('#public-map-layers');
        function showOptions(open) {
            options.hidden = !open;
            layerToggle.setAttribute('aria-expanded', String(open));
        }
        layerToggle.addEventListener('click', () => showOptions(options.hidden));
        for (const button of buttons) {
            button.addEventListener('click', () => {
                selectLayer(button.dataset.mapLayer);
                showOptions(false);
                layerToggle.focus();
            });
        }
        document.addEventListener('pointerdown', (event) => {
            if (!layerToggle.parentElement.contains(event.target)) showOptions(false);
        });
        root.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape' || options.hidden) return;
            event.preventDefault();
            showOptions(false);
            layerToggle.focus();
        });
        root.querySelector('[data-zoom-in]').addEventListener('click', () => map.zoomIn());
        root.querySelector('[data-zoom-out]').addEventListener('click', () => map.zoomOut());
        if (navigator.onLine) selectLayer('satellite');
        else setLayer(null, 'Offline. Showing the coastline.');
    }
    new ResizeObserver(() => map.invalidateSize({ pan: false })).observe(element);
    return map;
}

export function addPin(layer, point, { label, type, draggable = false, onSelect }) {
    const marker = L.marker(point, {
        title: label,
        draggable,
        icon: L.divIcon({
            className: `gis-pin gis-pin-${type}`,
            iconSize: [26, 32],
            iconAnchor: [13, 30],
        }),
    }).addTo(layer);
    marker.getElement().setAttribute('aria-label', label);
    if (onSelect) {
        marker.getElement().setAttribute('role', 'button');
        marker.on('click', onSelect);
        marker.getElement().addEventListener('keydown', (event) => {
            if (event.key !== ' ') return;
            event.preventDefault();
            onSelect();
        });
    }
    return marker;
}

export function fitPins(map, points, animate = false) {
    if (points.length) map.fitBounds(L.latLngBounds(points), { maxZoom: 13, padding: [32, 32], animate });
    else map.setView(cebu, 9, { animate });
}

export function connectPinEditor(map, form) {
    const preview = form.querySelector('[data-gis-preview], [data-preview-pin]');
    const status = form.querySelector('[data-gis-preview-message]');
    const latitude = form.elements.latitude;
    const longitude = form.elements.longitude;
    let pin;

    function mark(point, focus = false) {
        if (!point) {
            pin?.remove();
            pin = null;
            status.textContent = 'Enter valid latitude and longitude to preview the pin.';
            return;
        }
        if (!pin) {
            pin = addPin(map, point, {
                label: 'Preview pin. Drag to move or use the coordinate fields.',
                type: 'preview',
                draggable: true,
            });
            pin.on('dragend', () => setCoordinates(pin.getLatLng()));
        } else {
            pin.setLatLng(point);
        }
        status.textContent = `Preview at latitude ${point.lat}, longitude ${point.lng}. Verify the location before saving.`;
        if (focus) map.setView(point, Math.max(map.getZoom(), 13), { animate: false });
    }

    function setCoordinates(point) {
        const { lat, lng } = point.wrap();
        latitude.value = lat.toFixed(6);
        longitude.value = lng.toFixed(6);
        mark(coordinate(latitude.value, longitude.value));
    }

    function previewCoordinates(focus = false) {
        mark(coordinate(latitude.value, longitude.value), focus);
    }

    map.on('click', (event) => setCoordinates(event.latlng));
    preview.hidden = false;
    preview.addEventListener('click', () => {
        if (latitude.reportValidity() && longitude.reportValidity()) previewCoordinates(true);
    });
    [latitude, longitude].forEach((input) => input.addEventListener('input', () => previewCoordinates()));
    if (latitude.value && longitude.value) previewCoordinates(true);
}
