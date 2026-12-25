import { addPin, connectPinEditor, coordinate, fitPins, makeMap } from './gis-map';
import { connectExplorer } from './map-explorer';
import '../css/gis-workspace.css';
import { managePhotos } from './project-photo-manager';

document.querySelectorAll('[data-manager]').forEach(managePhotos);

const workspace = document.querySelector('[data-gis-workspace]');
if (workspace?.querySelector('[data-gis-map]')) {
    const map = makeMap(workspace);
    const editor = workspace.querySelector('[data-gis-editor]');
    const correcting = Boolean(editor?.elements.same_site);
    const points = [];

    const commodities = new Map([...workspace.querySelectorAll('[data-commodity]')].map(item => {
        const name = item.dataset.commodity;
        return [name.toLowerCase(), name];
    }));

    function sitePin(element, point, name, selected = false) {
        const species = element.dataset.species.trim();
        const commodity = commodities.get(species.toLowerCase());
        const publication = element.dataset.published === 'true' ? 'published' : 'unpublished';
        const label = [name, species || 'Unspecified commodity', publication, element.dataset.projectStatus].filter(Boolean).join(', ');
        const marker = addPin(map, point, {
            label: selected ? 'Selected location: ' + label : label,
            type: selected ? 'selected' : publication,
            onSelect: selected ? undefined : () => window.location.assign(element.href),
        });
        const pin = marker.getElement();
        if (commodity) {
            pin.dataset.commodity = commodity;
            pin.dataset.initial = commodity[0];
            if (selected) pin.classList.add('gis-pin-' + publication);
        }
        points.push(point);
    }

    workspace.querySelectorAll('[data-location-pin]').forEach((link) => {
        const point = coordinate(link.dataset.latitude, link.dataset.longitude);
        if (correcting || !point || link.getAttribute('aria-current') === 'location') return;
        sitePin(link, point, link.textContent.trim());
    });
    fitPins(map, points);

    const explorer = connectExplorer(workspace, map, () => {
        if (correcting) {
            const point = coordinate(editor.elements.latitude.value, editor.elements.longitude.value);
            if (point) map.setView(point, 13, { animate: false });
        } else fitPins(map, points);
    });
    const selected = workspace.querySelector('[data-selected-location]');
    if (selected && !editor) {
        const point = coordinate(selected.dataset.latitude, selected.dataset.longitude);
        if (point) {
            sitePin(selected, point, selected.querySelector('h3').textContent, true);
            explorer.select({ id: selected.dataset.siteId, point, name: selected.querySelector('h3').textContent, location: selected.dataset.location });
            map.setView(point, 13, { animate: false });
        }
    }
    if (editor) connectPinEditor(map, editor);
}

function depend(parent, child) {
    if (!parent || !child) return;
    const options = [...child.options].slice(1);
    function filter() {
        const current = child.value;
        child.replaceChildren(child.options[0], ...options.filter(option => option.dataset.parent === parent.value));
        child.value = current;
        if (!child.value) child.selectedIndex = 0;
        child.disabled = !parent.value;
    }
    parent.addEventListener('change', filter);
    filter();
}
depend(document.getElementById('mapping-association'), document.getElementById('mapping-project'));
const editor = workspace?.querySelector('[data-gis-editor]');
if (editor) {
    depend(editor.elements.municipality_id, editor.elements.barangay_id);
    editor.addEventListener('input', event => {
        if (editor.elements.same_site && event.target !== editor.elements.same_site) editor.elements.same_site.checked = false;
    });
    editor.addEventListener('submit', () => { editor.querySelector('[type=submit]').disabled = true; });
}

document.querySelectorAll('form[data-confirm]').forEach(form => {
    form.addEventListener('submit', event => {
        if (!window.confirm(form.dataset.confirm)) return event.preventDefault();
        const confirm = document.createElement('input');
        confirm.type = 'hidden';
        confirm.name = 'confirm';
        confirm.value = '1';
        form.append(confirm);
    });
});
