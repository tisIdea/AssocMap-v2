const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const publicPath = path.resolve(__dirname, '../../public');
const workerSource = fs.readFileSync(path.join(publicPath, 'sw.js'), 'utf8');
const registrationSource = fs.readFileSync(path.resolve(__dirname, '../../resources/js/pwa.js'), 'utf8');
const appUrl = 'https://assocmap.test/subapp/';
const cacheName = 'assocmap-public-v9';

const requestUrl = (request) => typeof request === 'string' ? request : request.url;

function cacheStorage(stores) {
    return {
        async keys() { return [...stores.keys()]; },
        async delete(name) { return stores.delete(name); },
        async open(name) {
            if (!stores.has(name)) stores.set(name, new Map());
            const store = stores.get(name);
            return {
                async put(request, response) { store.set(requestUrl(request), response.clone()); },
                async match(request) { return store.get(requestUrl(request))?.clone(); },
            };
        },
    };
}

function mockNetwork(requests) {
    let online = true;
    async function fetch(request, options) {
        requests.push({ url: requestUrl(request), options });
        if (!online) throw new TypeError('Network unavailable');
        const relative = decodeURIComponent(requestUrl(request).slice(appUrl.length));
        const file = path.join(publicPath, relative);
        if (fs.existsSync(file) && fs.statSync(file).isFile()) {
            return new Response(fs.readFileSync(file));
        }
        if (options.credentials === 'omit') return new Response(null, { status: 404 });
        return new Response('PRIVATE MEMBER DATA');
    }
    return { fetch, goOffline() { online = false; } };
}

function workerHarness() {
    const listeners = new Map();
    const stores = new Map();
    const requests = [];
    const caches = cacheStorage(stores);
    const network = mockNetwork(requests);
    const self = {
        location: { href: appUrl + 'sw.js' },
        addEventListener(name, callback) { listeners.set(name, callback); },
        async skipWaiting() { requests.push({ skipWaiting: true }); },
        clients: { async claim() {} },
    };
    vm.runInNewContext(workerSource, { self, caches, fetch: network.fetch, URL, Response });
    async function lifecycle(name) {
        let completion;
        listeners.get(name)({ waitUntil(promise) { completion = promise; } });
        await completion;
    }
    function request(route, method = 'GET', mode = 'navigate', referrer = appUrl) {
        let response;
        listeners.get('fetch')({
            request: { url: new URL(route, appUrl).href, method, mode, referrer, referrerPolicy: 'strict-origin-when-cross-origin' },
            respondWith(promise) { response = promise; },
        });
        return response;
    }
    return {
        stores, requests, caches, lifecycle, request, goOffline: network.goOffline,
        sendMessage(data) {
            let completion;
            listeners.get('message')({ data, waitUntil(promise) { completion = promise; } });
            return completion;
        },
    };
}

test('the page registers the worker and opens the offline page under the Laravel app URL', () => {
    const workerUrl = appUrl + 'sw.js';
    const listeners = new Map();
    const registrations = [];
    const redirects = [];
    let trainingDialogOpen = false;
    const document = {
        body: { dataset: { serviceWorkerUrl: workerUrl }, classList: { contains: () => false } },
        querySelector: selector => trainingDialogOpen && selector === 'dialog[data-training-offline-dialog][open]' ? {} : null,
    };
    const window = {
        isSecureContext: true,
        location: { protocol: 'https:', replace: (url) => redirects.push(url.href) },
        addEventListener: (event, callback) => listeners.set(event, callback),
    };
    const navigator = {
        serviceWorker: {
            controller: {},
            async register(url, options) {
                registrations.push([url.href, options.scope, options.updateViaCache]);
                return { addEventListener() {} };
            },
        },
        onLine: true,
    };

    vm.runInNewContext(registrationSource, { document, window, navigator, URL });
    assert.deepEqual(registrations, [[workerUrl, '/subapp/', 'none']]);
    trainingDialogOpen = true;
    listeners.get('offline')();
    assert.deepEqual(redirects, []);
    trainingDialogOpen = false;
    listeners.get('offline')();
    assert.deepEqual(redirects, [appUrl + 'offline.html']);
    navigator.onLine = false;
    const calls = [];
    listeners.get('submit')({
        preventDefault: () => calls.push('preventDefault'),
        stopImmediatePropagation: () => calls.push('stopImmediatePropagation'),
    });
    assert.deepEqual(calls, ['preventDefault', 'stopImmediatePropagation']);
    assert.equal(redirects.at(-1), appUrl + 'offline.html');
});

test('installation caches only listed public assets and uses anonymous fetches', async () => {
    const worker = workerHarness();
    await worker.lifecycle('install');
    const stored = [...worker.stores.get(cacheName).keys()];
    assert.deepEqual(stored.sort(), [
        'css/pwa-offline.css', 'css/pwa-ui.css', 'icons/icon-192.png', 'images/offline/admin-fixing.png', 'images/offline/settings-icon.png', 'js/pwa-offline.js', 'manifest.webmanifest', 'offline.html',
    ].map((asset) => appUrl + asset));
    assert.ok(stored.every((url) => !url.startsWith(appUrl + 'admin')));
    assert.ok(worker.requests.every(({ options }) => options.credentials === 'omit' && options.redirect === 'error'));
});

test('login, admin records and APIs always use the network without caching', async () => {
    const worker = workerHarness();
    await worker.lifecycle('install');
    const before = worker.stores.get(cacheName).size;
    for (const route of [
        'application', 'application/form', 'track-application', 'application/manage', 'application/manage/recover',
        'field-officer/member-applications',
        'field-officer/membership-applications/01970c1e-7083-7f10-a717-abb3d070f176',
        'field-officer/membership-applications/01970c1e-7083-7f10-a717-abb3d070f176/documents/0?preview=1',
        'login', 'account/security', 'account/sign-in?link_membership=1', 'account/signup', 'account/claims/synthetic',
        'admin', 'admin/areas?coverage=active', 'admin/areas/7', 'admin/associations',
        'admin/associations/7', 'admin/associations/7/president', 'admin/projects', 'admin/projects/create',
        'admin/projects/4', 'admin/projects/4/approval-document', 'admin/projects/4/sites',
        'gis', 'gis?view=list&q=cage&publication=unpublished', 'gis/locations/4?mode=edit',
        'projects/4/sites', 'projects/4/activity-summary', 'api/members?association=7',
        'projects/4/production', 'projects/4/issues', 'member/associations/7/activities',
        'member/associations/7/meetings', 'associations/7/membership-applications',
        'project-map', 'member/project-map', 'gis', 'member/project-status', 'field-officer/project-status',
        'projects/01970c1e-7083-7f10-a717-abb3d070f176/photos/01970c1e-7083-7f10-a717-abb3d070f177',
        'map/associations/01970c1e-7083-7f10-a717-abb3d070f176/sites/01970c1e-7083-7f10-a717-abb3d070f177',
        'map', 'map/project-sites.geojson?association=01970c1e-7083-7f10-a717-abb3d070f176',
        'map/associations/01970c1e-7083-7f10-a717-abb3d070f176', 'map/photos/01970c1e-7083-7f10-a717-abb3d070f176',
    ]) {
        const response = await worker.request(route);
        assert.equal(await response.text(), 'PRIVATE MEMBER DATA');
        assert.equal(worker.requests.at(-1).options.cache, 'no-store');
        assert.equal(worker.stores.get(cacheName).size, before);
    }
});

test('offline navigation shows only the generic page with paths anchored to the app scope', async () => {
    const worker = workerHarness();
    await worker.lifecycle('install');
    await worker.request('admin');
    worker.goOffline();
    const response = await worker.request('admin/associations/7/president');
    const html = await response.text();
    assert.equal(response.status, 503);
    assert.equal(response.headers.get('Cache-Control'), 'no-store');
    assert.ok(html.includes('Service temporarily unavailable.'));
    assert.ok(html.includes('<base href="' + appUrl + '">'));
    assert.ok(!html.includes('PRIVATE MEMBER DATA'));
    const api = await worker.request('api/members', 'GET', 'cors');
    assert.equal(api.type, 'error');
});

test('write requests use the network once and are never cached or queued', async () => {
    const worker = workerHarness();
    await worker.lifecycle('install');
    const before = worker.stores.get(cacheName).size;
    for (const method of ['POST', 'PUT', 'PATCH', 'DELETE']) {
        const requestCount = worker.requests.length;
        const formUrl = appUrl + 'admin/associations/create';
        await worker.request('admin/associations', method, 'navigate', formUrl);
        assert.equal(worker.requests.length, requestCount + 1);
        assert.equal(worker.requests.at(-1).options.cache, 'no-store');
        assert.equal(worker.requests.at(-1).options.referrer, formUrl);
        assert.equal(worker.requests.at(-1).options.referrerPolicy, 'strict-origin-when-cross-origin');
    }
    for (const route of ['application', 'track-application', 'application/manage/send', 'application/manage/resend',
        'application/manage/confirm', 'application/manage/act', 'application/manage/correct', 'application/manage/cancel',
        'account/returning-member', 'account/signup', 'account/signup/code', 'account/signup/verify',
        'account/signup/review', 'account/claims/synthetic', 'field-officer/membership-applications/01970c1e-7083-7f10-a717-abb3d070f176/verify']) {
        const count = worker.requests.length;
        await worker.request(route, 'POST', 'cors');
        assert.equal(worker.requests.length, count + 1);
        assert.equal(worker.requests.at(-1).options.cache, 'no-store');
    }
    const project = 'projects/01970c1e-7083-7f10-a717-abb3d070f176/';
    for (const [method, path] of [['POST', 'photos'], ['DELETE', 'photos/01970c1e-7083-7f10-a717-abb3d070f177'],
        ['POST', 'sites/01970c1e-7083-7f10-a717-abb3d070f177/archive']]) {
        await worker.request(project + path, method, 'cors');
        assert.equal(worker.requests.at(-1).options.cache, 'no-store');
    }
    for (const base of ['map/project-sites', 'project-map/locations', 'member/project-map/locations']) {
        await worker.request(base + '/01970c1e-7083-7f10-a717-abb3d070f176/route', 'POST', 'cors');
        assert.equal(worker.requests.at(-1).options.cache, 'no-store');
    }
    worker.goOffline();
    const response = await worker.request('admin/projects', 'POST');
    assert.equal(response.status, 503);
    assert.ok((await response.text()).includes('Service temporarily unavailable.'));
    assert.equal(worker.stores.get(cacheName).size, before);
});

test('cross-origin requests are not intercepted', () => {
    const worker = workerHarness();
    assert.equal(worker.request('https://another.test/api'), undefined);
    assert.equal(worker.requests.length, 0);
});

test('activation removes obsolete AssocMap caches and preserves unrelated caches', async () => {
    const worker = workerHarness();
    for (const name of ['assocmap-public-v3', 'AssocMap_old', 'another-app', cacheName]) {
        await worker.caches.open(name);
    }
    await worker.lifecycle('activate');
    assert.deepEqual([...worker.stores.keys()], ['another-app', cacheName]);
});

test('the worker waits for explicit activation before taking over', async () => {
    const worker = workerHarness();
    await worker.lifecycle('install');
    assert.equal(worker.requests.some((call) => call.skipWaiting), false);
    await worker.sendMessage({ type: 'SKIP_WAITING' });
    assert.equal(worker.requests.some((call) => call.skipWaiting), true);
});
