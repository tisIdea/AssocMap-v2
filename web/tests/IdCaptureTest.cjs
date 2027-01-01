// Exercise the ID upload controls without a camera or an OCR worker.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const view = fs.readFileSync('resources/views/public/application.blade.php', 'utf8');
const card = view.match(/<section data-id-capture[\s\S]*?<\/section>/)[0];
const inputs = card.match(/<input\b[^>]*>/g);
assert.equal(inputs.length, 1);
assert.match(inputs[0], /type="file"/);
assert.match(inputs[0], /accept="image\/jpeg,image\/png"/);
assert.doesNotMatch(inputs[0], /\scapture\b/);
assert.match(card, /Upload Photo/);
assert.doesNotMatch(card, /data-id-camera|<video|Use camera/i);

function element(dataset = {}) {
    return {
        dataset, hidden: true, files: [], handlers: {},
        addEventListener(name, handler) { this.handlers[name] = handler; },
        fire(name) { this.handlers[name](); },
        append(child) { this.child = child; },
        setAttribute(name, value) { this[name] = value; },
        removeAttribute(name) { delete this[name]; },
    };
}

const elements = new Map();
function lookup(selector) {
    if (!elements.has(selector)) elements.set(selector, element());
    return elements.get(selector);
}
const front = element({ idSideButton: 'front' });
const back = element({ idSideButton: 'back' });
const root = lookup('[data-id-capture]');
root.querySelector = lookup;
root.querySelectorAll = () => [front, back];
const type = lookup('[data-id-type]');
const input = lookup('#applicant-id');
const preview = lookup('[data-id-preview]');
const status = lookup('[data-id-status]');
const sideSelector = lookup('[data-id-side-selector]');
const revoked = [];
let id = 0;
const URL = {
    createObjectURL() { return `blob:${++id}`; },
    revokeObjectURL(url) { revoked.push(url); },
};
const window = { ...element(), events: [], dispatchEvent(event) { this.events.push(event); } };
class CustomEvent {
    constructor(type, options = {}) { this.type = type; this.detail = options.detail; }
}
vm.runInNewContext(fs.readFileSync('public/js/id-capture.js', 'utf8'), {
    document: { querySelector: lookup }, window, URL, CustomEvent,
});
const capture = window.AssocMapIdCapture;

function selectType(value) {
    type.value = value;
    type.fire('change');
}
function upload(file) {
    input.files = [file];
    input.fire('change');
}

selectType('PhilSys ID');
assert.equal(root.hidden, false);
assert.equal(sideSelector.hidden, false);
const frontFile = { type: 'image/png', size: 100 };
upload(frontFile);
assert.equal(capture.image('front'), frontFile);
assert.equal(lookup('[data-id-preview-panel]').hidden, false);
const scan = window.events.find(event => event.type === 'id-capture-image');
assert.equal(scan.detail.side, 'front');
assert.equal(scan.detail.blob, frontFile);
assert.equal(capture.isReading(), false, 'missing OCR bundle cannot leave processing pending');
assert.match(status.textContent, /manually/);
assert.ok(window.events.some(event => event.type === 'id-front-scan-complete'));

back.fire('click');
upload({ type: 'image/jpeg', size: 100 });
assert.match(lookup('[data-id-side-summary]').textContent, /Front: added · Back: added/);
front.fire('click');
assert.equal(preview.src, 'blob:1');
selectType('Philippine passport');
assert.equal(capture.image('front'), null);
assert.equal(capture.image('back'), null);
assert.equal(sideSelector.hidden, true);
assert.equal(lookup('[data-id-art]').dataset.idArt, 'passport');
assert.equal(lookup('[data-id-prompt]').textContent, 'Add passport data page');
assert.equal(lookup('[data-id-preview-panel]').hidden, true);
assert.deepEqual(revoked, ['blob:1', 'blob:2']);
for (const value of ['UMID', "Voter's ID", 'Other accepted government ID', 'ePhilID']) {
    selectType(value);
    assert.equal(sideSelector.hidden, true, value);
}
selectType("Driver's license");
assert.equal(sideSelector.hidden, false);
for (const file of [{ type: 'image/gif', size: 100 }, { type: 'image/png', size: 0 }, { type: 'image/jpeg', size: 5242881 }]) {
    upload(file);
    assert.equal(capture.image('front'), null);
    assert.match(status.textContent, /JPG or PNG image up to 5 MB/);
}
upload(frontFile);
upload({ type: 'image/jpeg', size: 5 * 1024 * 1024 });
assert.equal(preview.src, 'blob:4');
lookup('[data-clear-id]').fire('click');
assert.equal(capture.image('front'), null);
assert.equal(lookup('[data-id-empty]').hidden, false);
assert.deepEqual(revoked, ['blob:1', 'blob:2', 'blob:3', 'blob:4']);
selectType('');
assert.equal(root.hidden, true);
assert.equal(lookup('[data-id-type-hint]').hidden, false);
console.log('ID uploads, validation, OCR fallback, side switching and image cleanup passed.');
