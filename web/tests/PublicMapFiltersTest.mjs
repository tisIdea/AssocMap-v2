import assert from 'node:assert/strict';
import { matchesSite } from '../resources/js/public-map-filters.js';

const site = { name: 'Cage', associationName: 'Sea Group', project: 'Milkfish', municipality: 'Cebu', accepting: true };
assert.equal(matchesSite(site, 'milkfish', '', ''), true);
assert.equal(matchesSite(site, 'other', '', ''), false);
assert.equal(matchesSite(site, '', 'Bohol', ''), false);
assert.equal(matchesSite({ ...site, accepting: false }, '', '', 'open'), false);
assert.equal(matchesSite({ ...site, accepting: false }, 'sea group', 'Cebu', 'closed'), true);
assert.equal(matchesSite(site, '', '', 'closed'), false);
