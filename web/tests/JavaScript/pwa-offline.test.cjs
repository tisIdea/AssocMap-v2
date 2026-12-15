const { test } = require('node:test');
// Checks the offline notice and connection-retry behavior.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const sourcePath = path.resolve(__dirname, '../../public/js/pwa-offline.js');
function setup(fetch, animationEnvironment, failureType = 'connection') {
    const elements = Object.fromEntries(['offline-title', 'offline-description', 'offline-status', 'offline-retry', 'offline-continue'].map((id) => [id, {
        textContent: '', hidden: id === 'offline-continue', disabled: false,
        addEventListener(type, callback) { this[type] = callback; },
        focus() { this.focused = true; },
    }]));
    const document = {
        baseURI: 'https://assocmap.test/subapp/',
        body: { dataset: { failureType } },
        getElementById: (id) => elements[id],
        querySelector: (selector) => animationEnvironment?.elements[selector],
    };
    const window = animationEnvironment ? { matchMedia: () => animationEnvironment.motion } : undefined;
    vm.runInNewContext(fs.readFileSync(sourcePath, 'utf8'), { document, window, fetch, URL, AbortController, setTimeout, clearTimeout });
    return elements;
}

test('retry shows a restored message only after the application responds', async () => {
    let request;
    const el = setup(async (url, options) => { request = { url: url.href, options }; return { ok: true, redirected: false, type: 'basic', json: async () => ({ available: true }) }; });
    await el['offline-retry'].click({ preventDefault() {} });
    assert.equal(request.url, 'https://assocmap.test/subapp/connection-status');
    assert.equal(request.options.cache, 'no-store');
    assert.equal(request.options.credentials, 'omit');
    assert.match(el['offline-title'].textContent, /connection.*restored/i);
    assert.equal(el['offline-retry'].hidden, true);
    assert.equal(el['offline-continue'].hidden, false);
    assert.equal(el['offline-continue'].focused, true);
});

test('a successful connection check does not claim an unrelated server error is fixed', async () => {
    const el = setup(async () => ({ ok: true, json: async () => ({ available: true }) }), undefined, 'server');
    await el['offline-retry'].click();
    assert.match(el['offline-title'].textContent, /check complete/i);
    assert.match(el['offline-description'].textContent, /may still need attention/i);
    assert.equal(el['offline-continue'].hidden, false);
});

test('settings sticker rotates and stops when reduced motion is requested', () => {
    const animations = [];
    const elements = Object.fromEntries(['.offline-gear'].map((selector) => [selector, {
        animate(keyframes, options) {
            const animation = { selector, keyframes, options, cancelled: false, cancel() { this.cancelled = true; } };
            animations.push(animation);
            return animation;
        },
    }]));
    const motion = { matches: false, addEventListener(type, callback) { this.onChange = callback; } };
    setup(async () => ({ ok: true }), { elements, motion });
    assert.equal(animations.length, 1);
    assert.equal(animations[0].keyframes[1].transform, 'rotate(360deg)');
    motion.matches = true;
    motion.onChange();
    assert.ok(animations.every((animation) => animation.cancelled));
    motion.matches = false;
    motion.onChange();
    assert.equal(animations.length, 2);
});

test('retry keeps the offline page available if the network or server is unavailable', async () => {
    for (const fetch of [async () => { throw new TypeError('offline'); }, async () => ({ ok: false }), async () => ({ ok: true, json: async () => ({ available: false }) })]) {
        const el = setup(fetch);
        await el['offline-retry'].click({ preventDefault() {} });
        assert.match(el['offline-status'].textContent, /still.*unavailable/i);
        assert.equal(el['offline-retry'].disabled, false);
        assert.equal(el['offline-continue'].hidden, true);
    }
});
