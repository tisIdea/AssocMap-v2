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
    assert.equal(preview.application.details, undefined);
    assert.equal(preview.application.documents, undefined);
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
    const form = { action: '/track-application', dataset: {}, addEventListener: (name, fn) => { listeners[name] = fn; }, querySelector: () => makeElement(), reset(){} };
    Object.assign(fields, {
        '[data-tracking-form]': form, '[data-tracking-message]': {}, '[data-tracking-result]': { hidden: true },
        '[data-tracking-entry]': {},
        ...Object.fromEntries(['association', 'timeline', 'status', 'submitted', 'verification', 'next', 'count', 'rule',
            'schedule', 'records', 'history', 'upcoming', 'progress', 'reset', 'login', 'claim-link', 'existing', 'claim-status']
            .map(name => [`[data-tracking-${name}]`, makeElement()])),
    });
    fields['[data-tracking-association]'].focus = () => {};
    document.createElement = makeElement;
    window.AssocMapDevelopmentTesting = { enabled: () => true };
    window.addEventListener = () => {};
    let fetches = 0;
    let response;
    const fetch = async (url, options) => {
        fetches++;
        assert.equal(url, '/track-application');
        assert.equal(options.method, 'POST');
        assert.equal(options.cache, 'no-store');
        return response;
    };
    class FakeFormData { get(key) { return key === 'tracking_number' ? preview.application.tracking_number : null; } }
    vm.runInNewContext(fs.readFileSync('public/js/membership-tracking.js', 'utf8'), { document, window, FormData: FakeFormData, fetch, Date });
    await listeners.submit({ preventDefault() {} });
    assert.equal(fetches, 0);
    assert.equal(fields['[data-tracking-result]'].hidden, false);
    assert.equal(fields['[data-tracking-association]'].textContent, 'TEST Association');
    assert.equal(fields['[data-tracking-status]'].textContent, 'Current status: Submitted');
    assert.equal(fields['[data-tracking-entry]'].hidden, true);
    window.AssocMapDevelopmentTesting.enabled = () => false;
    const submit = () => listeners.submit({ preventDefault() {} });
    for (const [access, claim, login] of [
        ['claimable', true, false], ['linkable', false, false], ['pending_review', false, false], ['active', false, true], ['unavailable', false, false],
    ]) {
        response = { ok: true, json: async () => ({
            ...preview.application, status: 'approved', account_access: access, attendance: {streak: 3, history: [], upcoming: []},
        }) };
        await submit();
        assert.equal(fields['[data-tracking-claim-link]'].hidden, !claim);
        assert.equal(fields['[data-tracking-existing]'].hidden, !(claim || access === 'linkable'));
        assert.equal(fields['[data-tracking-login]'].hidden, !login);
        assert.equal(fields['[data-tracking-count]'].textContent, '3/3');
        assert.equal(fields['[data-tracking-schedule]'].hidden, true);
    }
    response = { ok: true, json: async () => ({
        ...preview.application, status: 'verified', attendance: {streak: 3, pending: true, history: [], upcoming: []},
    }) };
    await submit();
    assert.equal(fields['[data-tracking-count]'].textContent, '3/3');
    assert.match(fields['[data-tracking-next]'].textContent, /Pending Finalization/);
    assert.doesNotMatch(fields['[data-tracking-next]'].textContent, /are complete/);
    response = { ok: false, status: 422, json: async () => ({message: 'Internal details'}) };
    await submit();
    assert.match(fields['[data-tracking-message]'].textContent, /complete tracking number.*receipt/);
    assert.doesNotMatch(fields['[data-tracking-message]'].textContent, /Internal details/);
    assert.equal(fields['[data-tracking-result]'].hidden, true);
    response = { ok: false, status: 429 };
    await submit();
    assert.match(fields['[data-tracking-message]'].textContent, /Too many attempts/);
    assert.equal(fetches, 8);
    const next = window.AssocMapDevelopmentApplicationPreview.create();
    assert.match(next.application.tracking_number, /^TEST-EX-\d{8}-000002-[A-F0-9]{32}$/);
    assert.notEqual(next.application.tracking_number, preview.application.tracking_number);
    window.AssocMapDevelopmentApplicationPreview.clear();
    assert.equal(storage.size, 0);
    console.log('Simulated applications and tracking stay in the browser session.');
})().catch(error => { console.error(error); process.exitCode = 1; });
