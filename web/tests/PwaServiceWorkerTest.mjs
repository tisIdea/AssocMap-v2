// Checks pwa service worker behavior.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const workerSource = readFileSync(new URL('../public/sw.js', import.meta.url), 'utf8');
const registrationSource = readFileSync(new URL('../public/js/pwa-register.js', import.meta.url), 'utf8');

function loadWorker({ networkFails = false } = {}) {
    const listeners = new Map();
    const cachedFiles = [];
    const deletedCaches = [];
    const matchedFiles = [];
    const fetchedRequests = [];
    const fallback = { page: 'offline notice' };
    let clientsClaimed = false;
    let skippedWaiting = false;

    const context = {
        self: {
            addEventListener: (type, callback) => listeners.set(type, callback),
            clients: { claim: async () => { clientsClaimed = true; } },
            skipWaiting: () => { skippedWaiting = true; },
        },
        caches: {
            open: async () => ({ addAll: async files => cachedFiles.push(...files) }),
            keys: async () => ['assocmap-offline-v0', 'assocmap-offline-v1', 'other-app-cache'],
            delete: async name => { deletedCaches.push(name); return true; },
            match: async path => { matchedFiles.push(path); return fallback; },
        },
        fetch: async request => {
            fetchedRequests.push(request);
            if (networkFails) throw new Error('connection unavailable');
            return { page: 'online response' };
        },
        Response: { error: () => ({ page: 'network error' }) },
    };

    vm.runInNewContext(workerSource, context, { filename: 'sw.js' });

    return {
        listeners,
        cachedFiles,
        deletedCaches,
        matchedFiles,
        fetchedRequests,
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
        '/icons/icon-192.png',
    ]);
});

test('activation removes only old AssocMap caches', async () => {
    const worker = loadWorker();
    let work;
    worker.listeners.get('activate')({ waitUntil: promise => { work = promise; } });
    await work;

    assert.deepEqual(worker.deletedCaches, ['assocmap-offline-v0']);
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

    assert.equal(await response, worker.fallback);
    assert.deepEqual(worker.matchedFiles, ['/offline.html']);
});

test('uploads and non-navigation requests pass through untouched', () => {
    const worker = loadWorker();
    let responses = 0;

    for (const request of [
        { method: 'POST', mode: 'navigate' },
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

test('a waiting update activates only after the reload message', () => {
    const worker = loadWorker();
    assert.equal(worker.skippedWaiting, false);
    worker.listeners.get('message')({ data: { type: 'SKIP_WAITING' } });
    assert.equal(worker.skippedWaiting, true);
});

function loadRegistration({ hasController }) {
    const windowListeners = new Map();
    const workerListeners = new Map();
    const registrationListeners = new Map();
    const postedMessages = [];
    const appendedElements = [];
    let reloadCount = 0;

    const waitingWorker = { postMessage: message => postedMessages.push(message) };
    const registration = {
        waiting: waitingWorker,
        addEventListener: (type, callback) => registrationListeners.set(type, callback),
    };
    const serviceWorker = {
        controller: hasController ? { state: 'activated' } : null,
        register: async () => registration,
        addEventListener: (type, callback) => workerListeners.set(type, callback),
    };
    const document = {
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
        }),
        body: { append: element => appendedElements.push(element) },
    };
    const window = {
        isSecureContext: true,
        addEventListener: (type, callback) => windowListeners.set(type, callback),
        location: { reload: () => { reloadCount += 1; } },
    };

    vm.runInNewContext(registrationSource, {
        window,
        document,
        navigator: { serviceWorker },
        console,
    }, { filename: 'pwa-register.js' });

    return {
        windowListeners,
        workerListeners,
        registrationListeners,
        appendedElements,
        postedMessages,
        get reloadCount() { return reloadCount; },
    };
}

test('a waiting update asks before reloading an open form', async () => {
    const page = loadRegistration({ hasController: true });
    await page.windowListeners.get('load')();

    const notice = page.appendedElements[0];
    assert.equal(notice.className, 'pwa-update-notice');
    assert.match(notice.children[0].textContent, /Save your work/);

    page.workerListeners.get('controllerchange')();
    assert.equal(page.reloadCount, 0);

    notice.children[1].listeners.get('click')();
    assert.equal(page.postedMessages.length, 1);
    assert.equal(page.postedMessages[0].type, 'SKIP_WAITING');
    page.workerListeners.get('controllerchange')();
    assert.equal(page.reloadCount, 1);
});

test('first installation does not prompt or reload', async () => {
    const page = loadRegistration({ hasController: false });
    await page.windowListeners.get('load')();
    page.workerListeners.get('controllerchange')();

    assert.equal(page.appendedElements.length, 0);
    assert.equal(page.reloadCount, 0);
});
