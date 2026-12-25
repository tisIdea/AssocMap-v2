import L from 'leaflet';
import { connectDirections } from './public-map-directions';
import { connectPublicLayers } from './public-map-layers';
import { connectMyLocation } from './public-map-location';
import '../css/map-explorer.css';

export function connectExplorer(root, map, reset, located) {
    const coastline = connectPublicLayers(root, map);
    const routeLayer = L.layerGroup().addTo(map);
    const needle = root.querySelector('[data-compass-needle]');
    let site;
    let location;
    let start;

    function orient() {
        const origin = start ?? location;
        const target = site?.point;
        let bearing = 0;
        let label = 'North is up';
        if (origin && target && !origin.equals(target)) {
            const delta = (target.lng - origin.lng) * Math.PI / 180;
            const from = origin.lat * Math.PI / 180;
            const to = target.lat * Math.PI / 180;
            bearing = Math.atan2(Math.sin(delta) * Math.cos(to),
                Math.cos(from) * Math.sin(to) - Math.sin(from) * Math.cos(to) * Math.cos(delta)) * 180 / Math.PI;
            label = 'Bearing to site: ' + (Math.round(bearing) + 360) % 360 + '° from north';
        }
        needle.style.rotate = bearing + 'deg';
        needle.parentElement.title = label;
        needle.parentElement.setAttribute('aria-label', label);
    }

    connectMyLocation(root, map, point => {
        location = point;
        orient();
        coastline();
        located?.();
    });
    const directions = connectDirections(root, {
        start(point) {
            start = point && L.latLng(point.latitude, point.longitude);
            orient();
        },
        show(geometry, padding, partial) {
            const line = L.geoJSON(geometry, { interactive: false, style: { color: '#125db2', weight: 5 } }).addTo(routeLayer);
            const bounds = line.getBounds();
            if (partial) {
                const [longitude, latitude] = geometry.coordinates.at(-1);
                const label = document.createElement('span');
                label.textContent = `Route ends near ${partial.name}`;
                L.circleMarker([latitude, longitude], { radius: 6, color: '#00274e', fillOpacity: 1 })
                    .bindTooltip(label, { permanent: true, direction: 'top', className: 'map-endpoint' }).addTo(routeLayer);
                bounds.extend([partial.site[1], partial.site[0]]);
            }
            map.fitBounds(bounds, {
                paddingTopLeft: [padding.left, padding.top], paddingBottomRight: [padding.right, padding.bottom], maxZoom: 16, animate: false,
            });
        },
        clear: () => routeLayer.clearLayers(),
    });
    if (directions) {
        root.querySelector('[data-route-open]').addEventListener('click', () => {
            root.querySelector('[data-location-status]').textContent = '';
            root.querySelector('[data-gis-basemap-status]').textContent = '';
        });
        const pick = point => directions.pickPoint(point.wrap().lng, point.lat);
        map.on('click', event => pick(event.latlng));
        const canvas = map.getContainer();
        canvas.addEventListener('keydown', event => {
            if (event.target === canvas && event.key === 'Enter' && pick(map.getCenter())) event.preventDefault();
        });
        root.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !event.target.closest('dialog') && directions.isOpen) {
                event.preventDefault();
                directions.close(true);
            }
        });
    }

    root.querySelector('[data-map-controls]').hidden = false;
    root.querySelector('[data-map-reset]').addEventListener('click', reset);
    return {
        select(next) {
            site = next;
            directions?.selectSite(site);
            orient();
        },
        isRouting: () => directions?.isOpen,
    };
}

document.addEventListener('click', event => {
    const button = event.target.closest('[data-gallery] button');
    const gallery = button?.closest('[data-gallery]');
    if (!gallery || !button.matches('[data-enlarge], [data-thumb], [data-step]')) return;
    const thumbs = [...gallery.querySelectorAll('[data-thumb]')];
    const current = thumbs.findIndex(item => item.getAttribute('aria-pressed') === 'true');
    const index = button.hasAttribute('data-thumb') ? thumbs.indexOf(button)
        : (current + Number(button.dataset.step || 0) + thumbs.length) % thumbs.length;
    thumbs.forEach((item, i) => item.setAttribute('aria-pressed', String(i === index)));
    const image = thumbs[index].querySelector('img');
    const viewer = gallery.querySelector('dialog');
    if (button.hasAttribute('data-enlarge')) viewer.showModal();
    gallery.querySelectorAll(viewer.open ? '[data-main], [data-large]' : '[data-main]').forEach(item => {
        item.alt = image.alt;
        item.src = image.src;
    });
    gallery.querySelectorAll('[data-description]').forEach(item => { item.textContent = image.alt; });
    gallery.querySelectorAll('[data-position]').forEach(item => { item.textContent = (index + 1) + ' / ' + thumbs.length; });
});

document.addEventListener('error', event => {
    const item = event.target;
    if (item instanceof HTMLImageElement && item.closest('[data-gallery], [data-manager]')) {
        item.alt = 'Photo unavailable';
        if (item.matches('[data-main], [data-large]')) {
            item.closest('[data-gallery]').querySelectorAll('[data-description]').forEach(label => {
                label.textContent = 'Photo unavailable. Try another photo.';
            });
        }
    }
}, true);
