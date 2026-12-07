// Checks pwa service worker behavior.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const workerSource = readFileSync(new URL('../public/service-worker.js', import.meta.url), 'utf8');
const registrationSource = readFileSync(new URL('../public/js/pwa-register.js', import.meta.url), 'utf8');
const legacyWorkerSource = readFileSync(new URL('../public/sw.js', import.meta.url), 'utf8');

test('the old worker URL forwards to the renamed worker', () => {
    let imported;
    vm.runInNewContext(legacyWorkerSource, { importScripts: url => { imported = url; } });
    assert.equal(imported, '/service-worker.js');
});

function loadWorker({ networkFails = false } = {}) {
    const listeners = new Map();
    const cachedFiles = [];
    const deletedCaches = [];
    const matchedFiles = [];
    const fetchedRequests = [];
    const fetchOptions = [];
    const fallback = new Response('offline notice');
    let clientsClaimed = false;
    let skippedWaiting = false;

    const context = {
        self: {
            location: { origin: 'https://assocmap.test' },
            addEventListener: (type, callback) => listeners.set(type, callback),
            clients: { claim: async () => { clientsClaimed = true; } },
            skipWaiting: () => { skippedWaiting = true; },
        },
        caches: {
            open: async () => ({
                put: async path => cachedFiles.push(path),
                match: async path => { matchedFiles.push(path); return fallback.clone(); },
            }),
            keys: async () => ['assocmap-offline-v0', 'assocmap-offline-v1', 'assocmap-offline-v2', 'assocmap-offline-v3', 'assocmap-offline-v4', 'assocmap-offline-v5', 'assocmap-offline-v6', 'assocmap-offline-v7', 'assocmap-public-v7', 'other-app-cache'],
            delete: async name => { deletedCaches.push(name); return true; },
            match: async path => { matchedFiles.push(path); return fallback; },
        },
        fetch: async (request, options) => {
            fetchedRequests.push(request);
            fetchOptions.push(options);
            if (networkFails) throw new Error('connection unavailable');
            if (typeof request === 'string') return new Response('public asset');
            return { page: 'online response' };
        },
        Response,
        URL,
    };

    vm.runInNewContext(workerSource, context, { filename: 'service-worker.js' });

    return {
        listeners,
        cachedFiles,
        deletedCaches,
        matchedFiles,
        fetchedRequests,
        fetchOptions,
        fallback,
        get clientsClaimed() { return clientsClaimed; },
        get skippedWaiting() { return skippedWaiting; },
    };
}

test('installation caches only the public offline notice and its assets', async () => {
    const worker = loadWorker();
    let work;
    worker.listeners.get('install')({ waitUntil: promise => { work = promise; } });
    await work;

    assert.deepEqual(worker.cachedFiles, [
        '/offline.html',
        '/css/pwa-offline.css',
        '/css/pwa-ui.css',
        '/js/pwa-offline.js',
        '/js/pwa-register.js',
        '/icons/icon-192.png',
        '/images/offline/admin-fixing.png',
        '/images/offline/settings-icon.png',
    ]);
    assert.ok(worker.fetchOptions.every(options => options.credentials === 'omit' && options.redirect === 'error'));
});

test('activation removes only old AssocMap caches', async () => {
    const worker = loadWorker();
    let work;
    worker.listeners.get('activate')({ waitUntil: promise => { work = promise; } });
    await work;

    assert.deepEqual(worker.deletedCaches, ['assocmap-offline-v0', 'assocmap-offline-v1', 'assocmap-offline-v2', 'assocmap-offline-v3', 'assocmap-offline-v4', 'assocmap-offline-v5', 'assocmap-offline-v6', 'assocmap-offline-v7', 'assocmap-public-v7']);
    assert.equal(worker.clientsClaimed, true);
});

test('online navigation uses the network and does not save private pages', async () => {
    const worker = loadWorker();
    const request = { method: 'GET', mode: 'navigate' };
    let response;
    worker.listeners.get('fetch')({ request, respondWith: promise => { response = promise; } });

    assert.deepEqual(await response, { page: 'online response' });
    assert.deepEqual(worker.fetchedRequests, [request]);
    assert.deepEqual(worker.matchedFiles, []);
    assert.deepEqual(worker.cachedFiles, []);
});

test('offline navigation displays the cached notice', async () => {
    const worker = loadWorker({ networkFails: true });
    let response;
    worker.listeners.get('fetch')({
        request: { method: 'GET', mode: 'navigate' },
        respondWith: promise => { response = promise; },
    });

    const result = await response;
    assert.equal(result.status, 503);
    assert.equal(result.headers.get('Cache-Control'), 'no-store');
    assert.equal(await result.text(), 'offline notice');
    assert.deepEqual(worker.matchedFiles, ['/offline.html']);
});

test('offline script is served from the current public cache', async () => {
    const worker = loadWorker({ networkFails: true });
    let response;
    worker.listeners.get('fetch')({
        request: { method: 'GET', mode: 'same-origin', url: 'https://assocmap.test/js/pwa-offline.js' },
        respondWith: promise => { response = promise; },
    });

    assert.equal(await (await response).text(), 'offline notice');
    assert.deepEqual(worker.matchedFiles, ['/js/pwa-offline.js']);
    assert.deepEqual(worker.fetchedRequests, []);
});

test('non-navigation requests pass through untouched', () => {
    const worker = loadWorker();
    let responses = 0;

    for (const request of [
        { method: 'POST', mode: 'cors' },
        { method: 'GET', mode: 'cors' },
    ]) {
        worker.listeners.get('fetch')({
            request,
            respondWith: () => { responses += 1; },
        });
    }

    assert.equal(responses, 0);
    assert.deepEqual(worker.fetchedRequests, []);
});

test('OCR assets and ID uploads are never handled by the offline cache', () => {
    const worker = loadWorker();
    let intercepted = 0;
    for (const request of [
        { method: 'GET', mode: 'same-origin', url: 'https://assocmap.test/vendor/id-processing/opencv.js' },
        { method: 'GET', mode: 'same-origin', url: 'https://assocmap.test/vendor/id-processing/worker.min.js' },
        { method: 'GET', mode: 'same-origin', url: 'https://assocmap.test/vendor/id-processing/lang/eng.traineddata.gz' },
        { method: 'POST', mode: 'cors', url: 'https://assocmap.test/application' },
    ]) worker.listeners.get('fetch')({ request, respondWith: () => { intercepted++; } });
    assert.equal(intercepted, 0);
    assert.deepEqual(worker.cachedFiles, []);
});

test('a failed form navigation is attempted once and never queued', async () => {
    const worker = loadWorker({ networkFails: true });
    const request = { method: 'POST', mode: 'navigate', url: 'https://assocmap.test/application' };
    let response;
    worker.listeners.get('fetch')({ request, respondWith: promise => { response = promise; } });
    const result = await response;
    assert.equal(result.status, 503);
    assert.deepEqual(worker.fetchedRequests, [request]);
    assert.deepEqual(worker.cachedFiles, []);
});

test('cross-origin navigations are not intercepted', () => {
    const worker = loadWorker();
    let intercepted = false;
    worker.listeners.get('fetch')({
        request: { method: 'GET', mode: 'navigate', url: 'https://another.test/' },
        respondWith: () => { intercepted = true; },
    });
    assert.equal(intercepted, false);
});

test('a waiting update activates only after the reload message', () => {
    const worker = loadWorker();
    assert.equal(worker.skippedWaiting, false);
    worker.listeners.get('message')({ data: { type: 'SKIP_WAITING' }, waitUntil() {} });
    assert.equal(worker.skippedWaiting, true);
});

function loadRegistration({ hasController }) {
    const windowListeners = new Map();
    const workerListeners = new Map();
    const registrationListeners = new Map();
    const documentListeners = new Map();
    const postedMessages = [];
    const registrations = [];
    const appendedElements = [];
    let reloadCount = 0;
    let updateCount = 0;
    let now = 0;
    let interval;

    const waitingWorker = { postMessage: message => postedMessages.push(message) };
    const registration = {
        waiting: waitingWorker,
        update: async () => { updateCount += 1; },
        addEventListener: (type, callback) => registrationListeners.set(type, callback),
    };
    const serviceWorker = {
        controller: hasController ? { state: 'activated' } : null,
        register: async (url, options) => { registrations.push([url, options.updateViaCache]); return registration; },
        addEventListener: (type, callback) => workerListeners.set(type, callback),
    };
    const document = {
        visibilityState: 'visible',
        addEventListener: (type, callback) => documentListeners.set(type, callback),
        querySelector: selector => selector === '.pwa-update-notice'
            ? appendedElements.find(element => element.className === 'pwa-update-notice')
            : null,
        createElement: tag => ({
            tag,
            children: [],
            listeners: new Map(),
            setAttribute() {},
            addEventListener(type, callback) { this.listeners.set(type, callback); },
            append(...children) { this.children.push(...children); },
            remove() { const index = appendedElements.indexOf(this); if (index >= 0) appendedElements.splice(index, 1); },
        }),
        body: { append: element => appendedElements.push(element) },
    };
    const window = {
        isSecureContext: true,
        addEventListener: (type, callback) => windowListeners.set(type, callback),
        setInterval: callback => { interval = callback; },
        location: { reload: () => { reloadCount += 1; } },
    };

    vm.runInNewContext(registrationSource, {
        window,
        document,
        navigator: { serviceWorker },
        Date: { now: () => now },
        console,
    }, { filename: 'pwa-register.js' });

    return {
        windowListeners,
        workerListeners,
        registrationListeners,
        documentListeners,
        appendedElements,
        postedMessages,
        registrations,
        tick(time) { now = time; interval(); },
        get updateCount() { return updateCount; },
        get reloadCount() { return reloadCount; },
    };
}

test('a waiting update asks before reloading an open form', async () => {
    const page = loadRegistration({ hasController: true });
    await page.windowListeners.get('load')();
    assert.deepEqual(page.registrations, [['/service-worker.js', 'none']]);

    const notice = page.appendedElements[0];
    assert.equal(notice.className, 'pwa-update-notice');
    assert.match(notice.children[0].textContent, /Save your work/);

    notice.children[1].listeners.get('click')();
    assert.equal(page.postedMessages.length, 1);
    assert.equal(page.postedMessages[0].type, 'SKIP_WAITING');
    page.workerListeners.get('controllerchange')();
    assert.equal(page.reloadCount, 1);
});

test('an open visible page checks for updates at most once a minute', async () => {
    const page = loadRegistration({ hasController: true });
    await page.windowListeners.get('load')();
    page.tick(59000);
    assert.equal(page.updateCount, 0);
    page.tick(60000);
    assert.equal(page.updateCount, 1);
    page.tick(90000);
    assert.equal(page.updateCount, 1);
});

test('an update activated by another tab is offered without reloading the current page', async () => {
    const page = loadRegistration({ hasController: true });
    await page.windowListeners.get('load')();
    page.workerListeners.get('controllerchange')();

    assert.equal(page.reloadCount, 0);
    assert.equal(page.appendedElements.length, 1);
    assert.match(page.appendedElements[0].children[0].textContent, /Save your work/);
    page.appendedElements[0].children[1].listeners.get('click')();
    assert.equal(page.reloadCount, 1);
    assert.equal(page.postedMessages.length, 0);
});

test('first installation does not prompt or reload', async () => {
    const page = loadRegistration({ hasController: false });
    await page.windowListeners.get('load')();
    page.workerListeners.get('controllerchange')();

    assert.equal(page.appendedElements.length, 0);
    assert.equal(page.reloadCount, 0);
});
