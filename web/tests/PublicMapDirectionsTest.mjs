import assert from 'node:assert/strict';
import { test } from 'node:test';
import { connectDirections } from '../resources/js/public-map-directions.js';

test('route panel handles permission denial, a picked start, unavailable routes, and retry', async (t) => {
    function element() {
        const listeners = new Map();
        const attributes = new Map();
        return {
            hidden: true,
            addEventListener: (name, callback) => listeners.set(name, callback),
            fire: (name) => listeners.get(name)({ preventDefault() {} }),
            setAttribute: (name, value) => attributes.set(name, value),
            getAttribute: (name) => attributes.get(name) ?? null,
            removeAttribute: (name) => attributes.delete(name),
            toggleAttribute() {},
            focus() {},
            getBoundingClientRect: () => ({ width: 300, height: 600, left: 700, top: 50, bottom: 650, right: 1000 }),
            replaceChildren(...children) { this.children = children; },
        };
    }

    const elements = new Map();
    const root = {
        ...element(),
        getBoundingClientRect: () => ({ width: 1100, height: 800, left: 0, top: 0, bottom: 800, right: 1100 }),
        querySelector(selector) {
            if (!elements.has(selector)) elements.set(selector, element());
            return elements.get(selector);
        },
    };
    const get = (name) => root.querySelector(`[data-route-${name}]`);
    get('panel').dataset = { routeUrl: '/map/project-sites/__site__/route' };
    const restore = [];
    function mockGlobal(name, value) {
        const previous = Object.getOwnPropertyDescriptor(globalThis, name);
        Object.defineProperty(globalThis, name, { configurable: true, value });
        restore.push(() => previous ? Object.defineProperty(globalThis, name, previous) : delete globalThis[name]);
    }
    t.after(() => restore.reverse().forEach((reset) => reset()));
    mockGlobal('navigator', { onLine: true, geolocation: { getCurrentPosition: (_, onError) => onError({ code: 1 }) } });
    mockGlobal('FormData', class { get(field) { return field === 'mode' ? 'walk' : 'test-csrf'; } });
    mockGlobal('document', { createElement: element });
    const geometry = { type: 'LineString', coordinates: [[123.9, 10.2], [123.91, 10.2]] };
    const responses = [
        { status: 422, data: { code: 'no_route' } },
        { status: 503, data: {} },
        { status: 200, data: { geometry, duration: 240, distance: 570, steps: [{ instruction: 'Turn left', distance: 570 }] } },
        { status: 200, data: { geometry, duration: 240, distance: 570, steps: [], partial: { name: 'Test terminal', site: [123.92, 10.21] } } },
    ];
    mockGlobal('fetch', async (url, options) => {
        assert.equal(url, '/map/project-sites/01970c1e-7083-7f10-a717-abb3d070f176/route');
        assert.equal(options.method, 'POST');
        assert.equal(options.cache, 'no-store');
        assert.equal(options.headers['X-CSRF-TOKEN'], 'test-csrf');
        assert.deepEqual(JSON.parse(options.body), { longitude: 123.9, latitude: 10.2, mode: 'walk' });
        const { status, data } = responses.shift();
        return { ok: status === 200, status, json: async () => data };
    });
    let drawn;
    let endpoint;
    const directions = connectDirections(root, {
        show: (line, _padding, partial) => { drawn = line; endpoint = partial; },
        clear: () => { drawn = undefined; endpoint = undefined; },
    });
    directions.selectSite({ id: '01970c1e-7083-7f10-a717-abb3d070f176', name: 'Project site', location: 'Cebu' });
    get('open').fire('click');
    assert.equal(get('open').getAttribute('aria-expanded'), 'true');
    assert.equal(get('submit').disabled, true);
    get('gps').fire('click');
    assert.match(get('status').textContent, /permission was denied/);
    get('pick').fire('click');
    assert.equal(directions.pickPoint(123.9, 10.2), true);
    assert.equal(get('submit').disabled, false);
    navigator.onLine = false;
    await get('form').fire('submit');
    assert.match(get('status').textContent, /offline/);
    assert.equal(responses.length, 4);
    navigator.onLine = true;
    await get('form').fire('submit');
    assert.match(get('status').textContent, /couldn’t find a reliable route/);
    assert.equal(drawn, undefined);
    await get('form').fire('submit');
    assert.match(get('status').textContent, /temporarily unavailable/);
    await get('form').fire('submit');
    assert.deepEqual(drawn, geometry);
    assert.equal(get('duration').textContent, '4 min estimated');
    assert.equal(get('distance').textContent, '570 m');
    assert.match(get('steps').children[0].textContent, /Turn left/);
    assert.equal(get('partial').hidden, true);
    await get('form').fire('submit');
    assert.equal(get('partial').hidden, false);
    assert.match(get('partial-note').textContent, /Test terminal.*Public access and onward travel/);
    assert.deepEqual(endpoint.site, [123.92, 10.21]);
    assert.equal(drawn.coordinates.length, 2);
    get('close').fire('click');
    assert.equal(get('open').getAttribute('aria-expanded'), 'false');
    assert.equal(get('panel').hidden, true);
    assert.equal(drawn, undefined);
    assert.equal(endpoint, undefined);
});
