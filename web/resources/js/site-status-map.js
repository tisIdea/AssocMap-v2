import { addPin, coordinate, fitPins, makeMap } from './gis-map';
import { connectExplorer } from './map-explorer';
import '../css/gis-workspace.css';
import '../css/site-status-map.css';

const root = document.querySelector('[data-status-map]');
const select = root.querySelector('#status-site');
const details = root.querySelector('[data-site-details]');
const map = makeMap(root);
const points = [];
const markers = new Map();
const reset = () => fitPins(map, points, { paddingTopLeft: [52, 64], paddingBottomRight: [76, 90] });
const explorer = connectExplorer(root, map, reset);
let selected;

function show(option) {
    selected?.getElement().removeAttribute('aria-pressed');
    selected?.setZIndexOffset(0);
    selected = markers.get(option.value);
    select.value = option.value;
    details.hidden = !selected;
    if (!selected) {
        explorer.select(null);
        reset();
        return;
    }
    const site = JSON.parse(option.dataset.site);
    const point = selected.getLatLng();
    selected.setZIndexOffset(1000);
    selected.getElement().setAttribute('aria-pressed', 'true');
    map.panTo(point, { animate: false });
    site.location = [site.barangay, site.municipality].join(', ');
    site.project = [site.project_name, site.project_code].join(' · ');
    explorer.select({ point, name: site.name, location: site.location });
    details.querySelectorAll('[data-field]').forEach(field => {
        const value = site[field.dataset.field];
        field.textContent = Array.isArray(value) ? value.join('\n') || 'No active alerts' : value;
    });
    details.focus({ preventScroll: true });
    details.scrollIntoView({ block: 'nearest' });
}

for (const option of select.querySelectorAll('[data-site]')) {
    const site = JSON.parse(option.dataset.site);
    const point = coordinate(site.latitude, site.longitude);
    if (!point) continue;
    const marker = addPin(map, point, {
        type: 'monitoring',
        label: [site.name, site.status, site.condition, ...site.flags].join(', '),
        onSelect: () => show(option),
    });
    const pin = marker.getElement();
    pin.dataset.pinStatus = site.status;
    const icons = document.createElement('span');
    icons.className = 'status-pin-icons';
    for (const icon of site.icons) {
        icons.append(root.querySelector(`.status-key [data-alert-icon="${icon}"]`).cloneNode(true));
    }
    pin.append(icons);
    markers.set(option.value, marker);
    points.push(point);
}
select.addEventListener('change', () => show(select.selectedOptions[0]));
reset();
