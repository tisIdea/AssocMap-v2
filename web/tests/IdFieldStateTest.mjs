import assert from 'node:assert/strict';
import { createIdFieldState } from '../resources/js/id-field-state.js';

function field(value = '') {
    return { value, handler: null, addEventListener(name, handler) { if (name === 'input') this.handler = handler; },
        type(value) { this.value = value; this.handler(); } };
}
const fields = { first_name: field(), last_name: field(), sex: field() };
const state = createIdFieldState(name => fields[name], Object.keys(fields));
let before = state.snapshot(['first_name', 'last_name']);
fields.first_name.type('Manual');
assert.equal(state.apply({first_name:'Wrong',last_name:'Example'}, ['first_name','last_name'], before), 1);
assert.equal(fields.first_name.value, 'Manual');
assert.equal(fields.last_name.value, 'Example');
state.clear(['first_name','last_name']);
assert.equal(fields.first_name.value, 'Manual');
assert.equal(fields.last_name.value, '');
before = state.snapshot(['sex']);
fields.sex.type('Female');
fields.sex.type('');
assert.equal(state.apply({sex:'Male'}, ['sex'], before), 0);
assert.equal(fields.sex.value, '');
state.clear(['sex']);
assert.equal(state.apply({sex:'Male'}, ['sex'], state.snapshot(['sex'])), 0, 'Replacement must preserve an intentional manual clear.');
console.log('OCR respects manual corrections and clears only unchanged automatic values.');
