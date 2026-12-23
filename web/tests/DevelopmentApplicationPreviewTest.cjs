// Checks that simulated submission and tracking stay in the current browser tab.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const crypto = require('node:crypto').webcrypto;

(async () => {
    const storage = new Map();
    const sessionStorage = { setItem: (key, value) => storage.set(key, value), getItem: key => storage.get(key) ?? null, removeItem: key => storage.delete(key) };
    const fields = {
        '[data-ocr-field="first_name"]': { value: 'Maria' }, '[data-ocr-field="last_name"]': { value: 'Sample' },
        '[data-association]': { value: '0', selectedOptions: [{ textContent: 'Example Association' }] },
        '[data-development-test-mode]': {},
    };
    const uploaded = { dataset: { documentName: 'Barangay Certificate of Residency' }, files: [{ name: 'proof.pdf', content: 'not stored' }] };
    const document = { querySelector: selector => fields[selector] ?? null, querySelectorAll: selector => selector === '[data-document]' ? [uploaded] : [] };
    const window = {};
    vm.runInNewContext(fs.readFileSync('public/js/development-application-preview.js', 'utf8'), { document, window, sessionStorage, crypto, Uint8Array, Intl, Date });
    const preview = window.AssocMapDevelopmentApplicationPreview.create();
    assert.match(preview.application.tracking_number, /^TEST-EX-\d{8}-000001-[A-F0-9]{32}$/);
    assert.equal(preview.application.details.first_name, 'Example');
    assert.equal(preview.application.documents.length, 0);
    assert.doesNotMatch([...storage.values()].join(' '), /Maria|Sample|proof\.pdf|not stored|Example Association/);
    assert.equal(window.AssocMapDevelopmentApplicationPreview.lookup('wrong'), null);
    assert.equal(window.AssocMapDevelopmentApplicationPreview.lookup(preview.application.tracking_number).association, 'TEST Association');
    for (const key of ['tracking', 'status', 'association', 'date']) fields[`[data-test-receipt-${key}]`] = {};
    vm.runInNewContext(fs.readFileSync('public/js/application-receipt.js', 'utf8'), { document, window, Intl, Date });
    window.AssocMapApplicationReceipt.populate('test-', preview.application);
    assert.equal(fields['[data-test-receipt-association]'].textContent, 'TEST Association');
    assert.equal(fields['[data-test-receipt-status]'].textContent, 'Submitted');

    const listeners = {};
    const makeElement = () => ({ children: [], append(...items) { this.children.push(...items); }, replaceChildren() { this.children = []; }, setAttribute(){}, focus(){}, addEventListener(){} });
    const form = { dataset: { url: '/track-application' }, addEventListener: (name, fn) => { listeners[name] = fn; }, querySelector: () => makeElement(), reset(){} };
    Object.assign(fields, {
        '[data-tracking-form]': form, '[data-tracking-message]': {}, '[data-tracking-result]': { hidden: true },
        '[data-tracking-association]': {}, '[data-tracking-number]': {}, '[data-tracking-timeline]': makeElement(),
        '[data-tracking-documents]': makeElement(), '[data-tracking-entry]':{}, '[data-tracking-status]':{},
        '[data-tracking-submitted]':{}, '[data-tracking-privacy]':{}, '[data-tracking-toggle-code]':makeElement(),
        '[data-tracking-reset]':makeElement(),
        '[data-tracking-claim]':{}, '[data-tracking-claim-status]':{}, '[data-tracking-claim-link]':{},
        '[data-tracking-group="personal"]':makeElement(), '[data-tracking-group="contact"]':makeElement(), '[data-tracking-group="livelihood"]':makeElement(),
    });
    fields['[data-tracking-association]'].focus = () => {};
    document.createElement = makeElement;
    window.AssocMapDevelopmentTesting = { enabled: () => true };
    window.addEventListener = () => {};
    let fetches = 0;
    class FakeFormData { get(key) { return key === 'tracking_number' ? preview.application.tracking_number : null; } }
    vm.runInNewContext(fs.readFileSync('public/js/membership-tracking.js', 'utf8'), { document, window, FormData: FakeFormData, fetch: () => { fetches++; }, Date });
    await listeners.submit({ preventDefault() {} });
    assert.equal(fetches, 0);
    assert.equal(fields['[data-tracking-result]'].hidden, false);
    assert.equal(fields['[data-tracking-association]'].textContent, 'TEST Association');
    assert.equal(fields['[data-tracking-status]'].textContent, 'Current status: Submitted');
    assert.equal(fields['[data-tracking-entry]'].hidden, true);
    const next = window.AssocMapDevelopmentApplicationPreview.create();
    assert.match(next.application.tracking_number, /^TEST-EX-\d{8}-000002-[A-F0-9]{32}$/);
    assert.notEqual(next.application.tracking_number, preview.application.tracking_number);
    window.AssocMapDevelopmentApplicationPreview.clear();
    assert.equal(storage.size, 0);
    console.log('Simulated applications and tracking stay in the browser session.');
})().catch(error => { console.error(error); process.exitCode = 1; });
