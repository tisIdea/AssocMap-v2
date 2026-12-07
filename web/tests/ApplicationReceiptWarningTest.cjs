// Checks that both receipt dialogs ask before closing or opening the tracking page.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const control = () => ({ listeners: {}, addEventListener(event, callback) { this.listeners[event] = callback; } });
function receipt() {
    const close = control(), track = control();
    return { ...control(), closed: false, close() { this.closed = true; }, querySelector(selector) { return selector === '[data-receipt-close]' ? close : track; }, closeButton: close, trackButton: track };
}
const live = receipt(), preview = receipt();
const keep = control(), confirm = control();
const warning = { open: false, showModal() { this.open = true; }, close() { this.open = false; }, querySelector(selector) { return selector === '[data-receipt-keep]' ? keep : confirm; } };
const document = { querySelector(selector) { return selector === '#receipt-close-confirmation' ? warning : null; }, querySelectorAll() { return [live, preview]; } };
const window = { location: { assign(url) { this.lastUrl = url; } } };
vm.runInNewContext(fs.readFileSync('public/js/application-receipt.js', 'utf8'), { document, window, Intl, Date });

live.closeButton.listeners.click();
assert.equal(warning.open, true);
keep.listeners.click();
assert.equal(warning.open, false);
assert.equal(live.closed, false);
let prevented = false;
preview.listeners.cancel({ preventDefault() { prevented = true; } });
assert.equal(prevented, true);
assert.equal(warning.open, true);
confirm.listeners.click();
assert.equal(preview.closed, true);
live.trackButton.listeners.click({ preventDefault() { prevented = true; }, currentTarget: { href: '/track-application' } });
assert.equal(warning.open, true);
assert.equal(window.location.lastUrl, undefined);
confirm.listeners.click();
assert.equal(window.location.lastUrl, '/track-application');
assert.equal(live.closed, true);
console.log('Receipt warning protects close, Escape, and tracking navigation.');
