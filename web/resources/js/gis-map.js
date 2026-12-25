import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import '../css/gis-map.css';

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
    const status = root.querySelector('[data-gis-basemap-status]');
    const toggle = root.querySelector('[data-gis-streets]');
    const explorer = Boolean(root.querySelector('[data-layer-toggle]'));
    const map = L.map(element, {
        scrollWheelZoom: false,
        zoomControl: !explorer,
        maxZoom: 19,
        fadeAnimation: false,
        zoomAnimation: false,
        markerZoomAnimation: false,
    }).setView(cebu, 9);

    function reportBasemap(message) {
        status.textContent = message;
    }

    const pane = explorer ? map.createPane('coastline') : null;
    if (pane) pane.style.zIndex = '190';
    import('./philippines-coastline.json').then(({ default: land }) => {
        L.geoJSON({ type: 'MultiPolygon', coordinates: land.map((ring) => [ring]) }, {
            interactive: false,
            ...(pane && { pane: 'coastline' }),
            style: { color: '#819779', fillColor: '#dce6d3', fillOpacity: 1, weight: 1 },
            attribution: 'Coastline: <a href="https://www.naturalearthdata.com/">Natural Earth</a>',
        }).addTo(map);
    }).catch(() => reportBasemap('Coastline unavailable. You can still use pins, the location list, and coordinate fields.'));

    // The detailed layer is optional so the default view makes no third-party tile requests.
    const streets = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>',
    });
    toggle?.addEventListener('change', () => {
        reportBasemap('');
        if (toggle.checked) streets.addTo(map);
        else streets.remove();
    });
    streets.on('tileerror', () => {
        streets.remove();
        toggle.checked = false;
        reportBasemap('Street tiles could not load. Use the location list or enter coordinates to continue.');
    });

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

export function fitPins(map, points, options = {}) {
    if (points.length) map.fitBounds(L.latLngBounds(points), { maxZoom: 13, padding: [32, 32], animate: false, ...options });
    else map.setView(cebu, 9, { animate: false });
}

export function connectPinEditor(map, form) {
    const preview = form.querySelector('[data-gis-preview], [data-preview-pin]');
    const status = form.querySelector('[data-gis-preview-message]');
    const latitude = form.elements.latitude;
    const longitude = form.elements.longitude;
    const proposed = form.querySelector('[data-proposed-coordinates]');
    let pin;
    let revision = 0;

    function mark(point, focus = false) {
        if (proposed) proposed.value = point ? latitude.value + ', ' + longitude.value : 'Enter both coordinates';
        if (!point) {
            pin?.remove();
            pin = null;
            status.textContent = 'Enter valid latitude and longitude to preview the pin.';
            return;
        }
        if (!pin) {
            pin = addPin(map, point, {
                label: proposed ? 'Selected site. Drag to correct its location.' : 'Preview pin. Drag to move or use the coordinate fields.',
                type: 'preview',
                draggable: true,
            });
            pin.on('dragend', () => setCoordinates(pin.getLatLng()));
        } else {
            pin.setLatLng(point);
        }
        if (proposed && (!latitude.validity.valid || !longitude.validity.valid)) {
            status.textContent = 'Place the pin within Cebu bounds before saving.';
            return;
        }
        status.textContent = `Preview at latitude ${point.lat}, longitude ${point.lng}. Verify the location before saving.`;
        if (focus) map.setView(point, Math.max(map.getZoom(), 13), { animate: false });
    }

    function setCoordinates(point) {
        revision++;
        if (proposed) form.elements.same_site.checked = false;
        const { lat, lng } = point.wrap();
        latitude.value = lat.toFixed(6);
        longitude.value = lng.toFixed(6);
        mark(coordinate(latitude.value, longitude.value));
    }

    function previewCoordinates(focus = false) {
        mark(coordinate(latitude.value, longitude.value), focus);
    }

    form.querySelector('[data-gis-gps]')?.addEventListener('click', () => {
        const request = ++revision;
        const unavailable = () => {
            if (request === revision) status.textContent = 'Location unavailable. Tap the map or enter coordinates manually.';
        };
        if (!navigator.geolocation) return unavailable();
        status.textContent = 'Finding your current location…';
        navigator.geolocation.getCurrentPosition(({ coords }) => {
            if (request !== revision) return;
            setCoordinates(L.latLng(coords.latitude, coords.longitude));
            previewCoordinates(true);
        }, unavailable, { enableHighAccuracy: true, timeout: 10000 });
    });
    map.on('click', (event) => setCoordinates(event.latlng));
    preview.hidden = false;
    preview.addEventListener('click', () => {
        if (latitude.reportValidity() && longitude.reportValidity()) previewCoordinates(true);
    });
    [latitude, longitude].forEach(input => {
        input.addEventListener('input', () => {
            revision++;
            previewCoordinates();
        });
        if (proposed) input.addEventListener('change', () => previewCoordinates(true));
    });
    if (latitude.value && longitude.value) previewCoordinates(true);
}
