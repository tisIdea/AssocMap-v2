import mapboxgl from 'mapbox-gl';
import 'mapbox-gl/dist/mapbox-gl.css';
import 'mapbox-gl/dist/mapbox-gl.css';
import '../css/public-map-overrides.css';
import { emphasizeTerrain, keepLabelsUpright, publicStyles, useStaticSatelliteTiles } from './public-map-styles';

const center = [123.8, 10.32];
const position = ({ lng, lat }) => [lng, lat];

function waitForTiles(map) {
    return new Promise((resolve) => {
        const timeout = setTimeout(() => finish(false), 8000);
        const onIdle = () => finish(map.areTilesLoaded());
        // An idle map can still be blank after a tile fails to load.
        const onError = () => finish(false);
        function finish(ready) {
            clearTimeout(timeout);
            map.off('idle', onIdle);
            map.off('error', onError);
            resolve(ready);
        }
        map.on('idle', onIdle);
        map.on('error', onError);
    });
}

export async function makePublicMap(root) {
    const token = import.meta.env.VITE_MAPBOX_ACCESS_TOKEN;
    if (!token || !navigator.onLine || !mapboxgl.supported()) return null;

    async function loadStyle(key) {
        const url = new URL(`https://api.mapbox.com/styles/v1/mapbox/${publicStyles[key]}`);
        url.searchParams.set('access_token', token);
        const response = await fetch(url, { signal: AbortSignal.timeout(8000) });
        if (!response.ok) throw new Error('Map style unavailable');
        const style = await response.json();
        if (key === 'satellite') useStaticSatelliteTiles(style, token);
        if (key === 'terrain') emphasizeTerrain(style);
        return keepLabelsUpright(style);
    }

    const container = root.querySelector('[data-gis-map]');
    const status = root.querySelector('[data-gis-basemap-status]');
    status.textContent = 'Loading map…';
    let style;
    try {
        style = await loadStyle('satellite');
    } catch {
        return null;
    }

    const animate = !matchMedia('(prefers-reduced-motion: reduce)').matches;
    const map = new mapboxgl.Map({
        container, style, center, accessToken: token, zoom: 8, maxZoom: 19,
        pitch: 0, maxPitch: 55, projection: 'mercator', dragRotate: false, pitchWithRotate: false,
        touchPitch: false, attributionControl: false, renderWorldCopies: false,
        fadeDuration: animate ? 230 : 0,
    });
    map.touchZoomRotate.disableRotation();
    if (!await waitForTiles(map)) {
        map.remove();
        return null;
    }
    root.classList.add('map-app-vector');
    status.textContent = '';

    const tiltControl = root.querySelector('[data-map-tilt-control]');
    const tiltButton = tiltControl.querySelector('button');
    tiltButton.addEventListener('click', () => {
        const tilted = tiltButton.getAttribute('aria-pressed') !== 'true';
        tiltButton.setAttribute('aria-pressed', String(tilted));
        map.easeTo({ pitch: tilted ? 55 : 0, duration: animate ? 320 : 0 });
    });
    map.on('pitchend', () => tiltButton.setAttribute('aria-pressed', String(map.getPitch() > 0)));
    tiltControl.hidden = false;

    const credits = root.querySelector('[data-map-credits]');
    const attribution = new mapboxgl.AttributionControl({ compact: false });
    map.addControl(attribution);
    credits.append(container.querySelector('.mapboxgl-ctrl-attrib'));
    const creditsToggle = root.querySelector('[data-map-credits-toggle]');
    creditsToggle.addEventListener('click', () => {
        creditsToggle.setAttribute('aria-expanded', String(creditsToggle.getAttribute('aria-expanded') !== 'true'));
    });

    const picker = root.querySelector('#public-map-layers');
    const toggle = root.querySelector('[data-layer-toggle]');
    const buttons = [...picker.querySelectorAll('[data-map-layer]')];
    let active = 'satellite';
    let switching = false;

    function showPicker(open) {
        picker.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
    }

    function markStyle(key) {
        for (const button of buttons) button.setAttribute('aria-pressed', String(button.dataset.mapLayer === key));
        root.querySelector('[data-layer-label]').textContent =
            buttons.find((button) => button.dataset.mapLayer === key).textContent.trim();
    }

    async function selectStyle(key) {
        if (switching || key === active) return;
        switching = true;
        for (const button of buttons) button.disabled = true;
        status.textContent = 'Loading map style…';
        let preview;
        try {
            const next = await loadStyle(key);
            if (animate) {
                // Capture the rendered frame before Mapbox replaces its sources.
                preview = await new Promise((resolve) => {
                    const timeout = setTimeout(() => resolve(null), 200);
                    map.once('render', () => {
                        clearTimeout(timeout);
                        const canvas = map.getCanvas();
                        const snapshot = document.createElement('canvas');
                        snapshot.width = canvas.width;
                        snapshot.height = canvas.height;
                        snapshot.className = 'map-style-preview';
                        const context = snapshot.getContext('2d');
                        if (context) context.drawImage(canvas, 0, 0);
                        resolve(context ? snapshot : null);
                    });
                    map.triggerRepaint();
                });
                if (preview) map.getCanvas().after(preview);
            }
            const ready = waitForTiles(map);
            map.setStyle(next, { diff: false });
            if (!await ready) {
                map.setStyle(style, { diff: false });
                await waitForTiles(map);
                throw new Error('Map tiles unavailable');
            }
            style = next;
            active = key;
            markStyle(key);
            status.textContent = '';
        } catch {
            status.textContent = 'Map style unavailable. Showing the previous style.';
        } finally {
            if (preview) {
                preview.animate([{ opacity: 1 }, { opacity: 0 }], 230).finished
                    .then(() => preview.remove(), () => preview.remove());
            }
            for (const button of buttons) button.disabled = false;
            switching = false;
        }
    }

    markStyle(active);
    // Terrain uses vector contours and is available only after Mapbox GL starts.
    picker.querySelector('[data-map-layer="terrain"]').hidden = false;
    toggle.addEventListener('click', () => showPicker(picker.hidden));
    for (const button of buttons) button.addEventListener('click', () => {
        showPicker(false);
        toggle.focus();
        selectStyle(button.dataset.mapLayer);
    });
    document.addEventListener('pointerdown', (event) => {
        if (!toggle.parentElement.contains(event.target)) showPicker(false);
    });
    root.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || picker.hidden) return;
        event.preventDefault();
        showPicker(false);
        toggle.focus();
    });
    const duration = animate ? 300 : 0;
    root.querySelector('[data-zoom-in]').addEventListener('click', () => map.zoomIn({ duration }));
    root.querySelector('[data-zoom-out]').addEventListener('click', () => map.zoomOut({ duration }));
    new ResizeObserver(() => map.resize()).observe(container);

    const markers = [];
    let routeGeometry;
    let routeEndpoint;
    const routeSource = 'assocmap-directions';

    function drawRoute() {
        if (!routeGeometry) return;
        const data = { type: 'Feature', properties: {}, geometry: routeGeometry };
        const source = map.getSource(routeSource);
        if (source) {
            source.setData(data);
            return;
        }
        map.addSource(routeSource, { type: 'geojson', data });
        for (const [suffix, color, width] of [['outline', '#fff', 9], ['line', '#125db2', 5]]) {
            map.addLayer({
                id: `${routeSource}-${suffix}`, type: 'line', source: routeSource,
                layout: { 'line-cap': 'round', 'line-join': 'round' },
                paint: { 'line-color': color, 'line-width': width },
            });
        }
    }

    // Basemap swaps replace custom sources and layers.
    map.on('style.load', drawRoute);
    return {
        animate,
        compass: {
            getBearing: () => -map.getBearing(),
            rotateTo: (bearing, duration) => map.rotateTo(-bearing, { duration }),
            on: (event, callback) => map.on(event, callback),
        },
        onClick: (callback) => map.on('click', callback),
        centerPoint: () => map.getCenter().wrap().toArray(),
        showRoute(geometry, padding, partial) {
            routeGeometry = geometry;
            if (map.isStyleLoaded()) drawRoute();
            else map.once('idle', drawRoute);
            const bounds = new mapboxgl.LngLatBounds();
            geometry.coordinates.forEach((point) => bounds.extend(point));
            if (partial) {
                const label = document.createElement('span');
                label.className = 'map-route-endpoint';
                label.textContent = `Route ends near ${partial.name}`;
                routeEndpoint = new mapboxgl.Marker({ element: label, anchor: 'bottom' })
                    .setLngLat(geometry.coordinates.at(-1)).addTo(map);
                bounds.extend(partial.site);
            }
            map.fitBounds(bounds, { padding, maxZoom: 16, duration });
        },
        clearRoute() {
            routeEndpoint?.remove();
            routeEndpoint = null;
            routeGeometry = null;
            for (const id of [`${routeSource}-line`, `${routeSource}-outline`]) {
                if (map.getLayer(id)) map.removeLayer(id);
            }
            if (map.getSource(routeSource)) map.removeSource(routeSource);
        },
        setView: (point, zoom) => map.easeTo({ center: position(point), zoom: zoom - 1, duration }),
        fitPins(points) {
            if (!points.length) {
                map.easeTo({ center, zoom: 8, duration });
                return;
            }
            const bounds = new mapboxgl.LngLatBounds();
            for (const point of points) bounds.extend(position(point));
            map.fitBounds(bounds, { padding: 32, maxZoom: 12, duration });
        },
        addPin(point, label, onSelect) {
            const pin = document.createElement('button');
            pin.type = 'button';
            pin.className = 'gis-pin gis-pin--published';
            pin.setAttribute('aria-label', label);
            pin.title = label;
            pin.addEventListener('click', (event) => {
                event.stopPropagation();
                onSelect(pin);
            });
            markers.push(new mapboxgl.Marker({ element: pin, anchor: 'center' }).setLngLat(position(point)).addTo(map));
            return pin;
        },
        clearPins() {
            for (const marker of markers.splice(0)) marker.remove();
        },
        showLocation: locationDisplay(map, duration),
    };
}

function locationDisplay(map, duration) {
    let marker;
    let resizeAccuracy;
    return (point, accuracy) => {
        marker?.remove();
        if (resizeAccuracy) map.off('move', resizeAccuracy);
        if (!point) return;
        const dot = document.createElement('span');
        dot.className = 'mapbox-location-dot';
        dot.setAttribute('aria-hidden', 'true');
        const ring = document.createElement('span');
        dot.append(ring);
        const coords = position(point);
        marker = new mapboxgl.Marker({ element: dot }).setLngLat(coords).addTo(map);
        let zoom = Math.max(map.getZoom(), 15);
        if (Number.isFinite(accuracy) && accuracy > 0) {
            const bounds = new mapboxgl.LngLat(...coords).toBounds(accuracy);
            const camera = map.cameraForBounds(bounds, { padding: 48, bearing: map.getBearing() });
            if (camera) zoom = Math.min(zoom, camera.zoom);
            resizeAccuracy = () => {
                const north = map.project([point.lng, bounds.getNorth()]);
                const middle = map.project(coords);
                const diameter = Math.hypot(north.x - middle.x, north.y - middle.y) * 2;
                ring.style.width = ring.style.height = `${diameter}px`;
            };
            map.on('move', resizeAccuracy);
            resizeAccuracy();
        }
        map.easeTo({ center: coords, zoom, duration });
    };
}
