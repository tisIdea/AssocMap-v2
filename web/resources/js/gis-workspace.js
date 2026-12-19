import { addPin, connectPinEditor, coordinate, fitPins, makeMap } from './gis-map';
import '../css/gis-workspace.css';

const workspace = document.querySelector('[data-gis-workspace]');
if (workspace?.querySelector('[data-gis-map]')) {
    const map = makeMap(workspace);
    const editor = workspace.querySelector('[data-gis-editor]');
    const points = [];

    workspace.querySelectorAll('[data-location-pin]').forEach((link) => {
        const point = coordinate(link.dataset.latitude, link.dataset.longitude);
        if (!point || (editor && link.getAttribute('aria-current') === 'location')) return;
        const published = link.dataset.published === 'true';
        const status = link.dataset.projectStatus || (published ? 'Published' : 'Unpublished');
        const label = `${link.textContent.trim()} (${status})`;
        addPin(map, point, {
            label,
            type: published ? 'published' : 'unpublished',
            onSelect: () => window.location.assign(link.href),
        });
        points.push(point);
    });
    fitPins(map, points);

    const selected = workspace.querySelector('[data-selected-location]');
    if (selected && !editor) {
        const point = coordinate(selected.dataset.latitude, selected.dataset.longitude);
        if (point) {
            addPin(map, point, { label: 'Selected location', type: 'selected' });
            map.setView(point, 13, { animate: false });
        }
    }
    if (editor) connectPinEditor(map, editor);
}
