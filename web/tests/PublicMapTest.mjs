import assert from 'node:assert/strict';
import { matchesSite } from '../resources/js/public-map-filters.js';
import { mapboxTileUrl } from '../resources/js/mapbox-tiles.js';

const site = {
    id: '01970c1e-7083-7f10-a717-abb3d070f176',
    associationId: '01970c1e-7083-7f10-a717-abb3d070f177',
    name: 'Cage site', associationName: 'Community Association', project: 'Milkfish cages',
    species: 'Milkfish', farmingMethod: 'Cage culture', municipality: 'Cebu City', municipalityId: 83, accepting: true,
};
assert.equal(matchesSite(site, ' Community ', '83', 'open'), true);
assert.equal(matchesSite(site, 'Milkfish', '', 'open'), true);
assert.equal(matchesSite(site, 'Milkfish', '84', ''), false);
assert.equal(matchesSite(site, '', '83', 'closed'), false);
assert.equal(matchesSite(site, 'unknown', '', ''), false);

assert.equal(matchesSite(site, 'community', '83', 'open', 'Milkfish', 'Cage culture'), true);
assert.equal(matchesSite(site, '', '', '', 'Tilapia', ''), false);
assert.equal(matchesSite(site, '', '', '', '', 'Pond'), false);

assert.equal(mapboxTileUrl('', 'streets-v12'), null);
assert.equal(mapboxTileUrl('sk.example.test', 'streets-v12'), null);
assert.equal(mapboxTileUrl('pk.example.test', 'unlisted-style'), null);
assert.match(mapboxTileUrl('pk.example.test', 'streets-v12'), /\/tiles\/256\//);
assert.match(mapboxTileUrl('pk.example.test', 'satellite-streets-v12', { highDensity: true }), /\/tiles\/512\/.+@2x\?/);
