import assert from 'node:assert/strict';
import { streetLevelUrl } from '../resources/js/street-level-imagery.js';

const url = new URL(streetLevelUrl({ lat: 10.3157, lng: 123.8854 }));
assert.equal(url.origin, 'https://www.google.com');
assert.equal(url.pathname, '/maps/@');
assert.deepEqual(Object.fromEntries(url.searchParams), {
    api: '1',
    map_action: 'pano',
    viewpoint: '10.3157,123.8854',
});
assert.ok(streetLevelUrl({ lat: 0, lng: 0 }));

for (const point of [
    undefined, null, {}, { lat: '', lng: 123 }, { lat: false, lng: 123 },
    { lat: 10, lng: Infinity }, { lat: NaN, lng: 123 }, { lat: 123, lng: 10 },
    { lat: 10, lng: 181 },
]) {
    assert.equal(streetLevelUrl(point), null);
}
