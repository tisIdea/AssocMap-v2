import assert from 'node:assert/strict';
import { matchesSite } from '../resources/js/public-map-filters.js';

const site = { name: 'Cage', associationName: 'Sea Group', project: 'Milkfish', municipality: 'Cebu', accepting: true };
assert.equal(matchesSite(site, 'milkfish', '', ''), true);
assert.equal(matchesSite(site, 'other', '', ''), false);
assert.equal(matchesSite(site, '', 'Bohol', ''), false);
assert.equal(matchesSite({ ...site, accepting: false }, '', '', 'open'), false);
assert.equal(matchesSite({ ...site, accepting: false }, 'sea group', 'Cebu', 'closed'), true);
assert.equal(matchesSite(site, '', '', 'closed'), false);

const farm = { ...site, species: 'Milkfish', farmingMethod: 'Fish cage' };
assert.equal(matchesSite(farm, 'sea group', 'Cebu', 'open', 'Milkfish', 'Fish cage'), true);
assert.equal(matchesSite(farm, '', 'Cebu', 'open', 'Tilapia', 'Fish cage'), false);
assert.equal(matchesSite(farm, '', 'Cebu', 'open', 'Milkfish', 'Fishpond'), false);
assert.equal(matchesSite(site, '', '', '', 'Milkfish', ''), false);
assert.equal(matchesSite(site, '', '', '', '', 'Fish cage'), false);
