import L from 'leaflet';

// This viewport envelope keeps automatic GPS recentering near the project area.
// It is not an administrative boundary and does not change site visibility or eligibility.
const projectArea = L.latLngBounds([8.9, 122.3], [11.8, 125.2]);
const locationErrors = {
    1: 'Location permission denied. Allow location access in your browser and try again.',
    2: 'Your location is unavailable. Check your device location settings and try again.',
    3: 'Location request timed out. Try again.',
};

export function connectMyLocation(root, map, onLocated, showVectorLocation) {
    const button = root.querySelector('[data-map-locate]');
    if (!button) return;

    const status = root.querySelector('[data-location-status]');
    const location = map ? L.layerGroup().addTo(map) : null;
    let dismissTimer;
    let fade;

    function report(message, state) {
        // Cancel the previous toast so a retry cannot dismiss its own feedback early.
        clearTimeout(dismissTimer);
        fade?.cancel();
        status.textContent = message;
        button.dataset.locationState = state;
        button.setAttribute('aria-busy', String(state === 'loading'));
        button.setAttribute('aria-disabled', String(state === 'loading'));
        if (state === 'loading') return;

        dismissTimer = setTimeout(() => {
            if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
                status.textContent = '';
                return;
            }
            fade = status.animate([{ opacity: 1 }, { opacity: 0 }], 200);
            fade.onfinish = () => { status.textContent = ''; };
        }, 5000);
    }

    function showPosition({ coords }) {
        const point = L.latLng(coords.latitude, coords.longitude);
        if (!projectArea.contains(point)) {
            location?.clearLayers();
            showVectorLocation?.(null);
            report('You are outside the project map area. You can still browse published sites.', 'error');
            return;
        }

        if (showVectorLocation) {
            showVectorLocation(point, coords.accuracy);
            onLocated();
            report('Location found.', 'located');
            return;
        }
        location.clearLayers();
        let zoom = Math.max(map.getZoom(), 16);
        if (Number.isFinite(coords.accuracy) && coords.accuracy > 0) {
            const accuracy = L.circle(point, { radius: coords.accuracy, className: 'map-location-accuracy', interactive: false }).addTo(location);
            zoom = Math.min(zoom, map.getBoundsZoom(accuracy.getBounds(), false, [48, 48]));
        }
        L.circleMarker(point, { radius: 7, className: 'map-location-dot', interactive: false }).addTo(location);
        onLocated();
        map.setView(point, zoom, { animate: false });
        report('Location found.', 'located');
    }

    button.addEventListener('click', () => {
        if (button.getAttribute('aria-busy') === 'true') return;
        if (!window.isSecureContext || !navigator.geolocation) {
            report('Location requires a supported browser and a secure connection.', 'error');
            return;
        }

        report('Finding your location…', 'loading');
        // Keep this one-time position in the current map only.
        navigator.geolocation.getCurrentPosition(showPosition, (error) => {
            report(locationErrors[error.code] ?? locationErrors[2], 'error');
        }, { timeout: 10000, maximumAge: 0, enableHighAccuracy: true });
    });
}
