import assert from 'node:assert/strict';
import { mapboxTileUrl } from '../resources/js/mapbox-tiles.js';

assert.equal(mapboxTileUrl('', 'streets-v12'), null);
assert.equal(mapboxTileUrl('pk.test', 'unknown'), null);
assert.match(mapboxTileUrl('pk.test', 'streets-v12'), /streets-v12\/tiles\/256\/\{z\}\/\{x\}\/\{y\}\?access_token=pk.test$/);
assert.match(mapboxTileUrl('pk.test', 'satellite-streets-v12'), /satellite-streets-v12\/tiles\/512\/\{z\}\/\{x\}\/\{y\}\?/);
assert.match(mapboxTileUrl('pk.test', 'satellite-streets-v12', { highDensity: true }), /\{y\}@2x\?/);
assert.match(mapboxTileUrl('pk.test&x=1', 'streets-v12'), /pk.test%26x%3D1$/);
