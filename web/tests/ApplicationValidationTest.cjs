// Ensure incomplete applications cannot reach confirmation and errors clear on correction.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function field(selector, value, extra = {}) {
    const attributes = {}, events = {};
    return { value, required: true, validity: {valid: true}, name: '', ...extra, events,
        matches: query => query === selector,
        setAttribute: (key, val) => { attributes[key] = val; }, getAttribute: key => attributes[key] || '',
        addEventListener: (name, fn) => { events[name] = fn; },
        insertAdjacentElement(_where, node) { this.message = node; },
        closest(query) { return query === '[data-application-step]' ? {dataset:{applicationStep:'1'}} : {classList:{toggle(){ }}, append() {}}; },
        focus() { this.focused = true; }, parentElement: {append(){}}, attributes,
    };
}
const first = field('[data-ocr-field="first_name"]', '');
const privacy = field('[data-privacy-check]', '', {checked:false});
const button = { setAttribute(key, value) { this[key] = value; } };
const toast = {hidden:true};
const lookup = {'[data-normal-submit]':button, '[data-application-toast]':toast, '[data-ocr-field="first_name"]':first, '[data-privacy-check]':privacy};
const document = { querySelector: key => lookup[key] || null, querySelectorAll: () => [], createElement: () => ({}) };
let step;
const window = {AssocMapApplicationForm:{showStep:value => {step = value;}}};
vm.runInNewContext(fs.readFileSync('public/js/application-validation.js', 'utf8'), {document,window,clearTimeout(){},setTimeout(){return 1;}});
assert.equal(button['aria-disabled'], 'true');
assert.equal(window.AssocMapApplicationValidation.validate(true), false);
assert.equal(first.attributes['aria-invalid'], 'true');
assert.equal(privacy.attributes['aria-invalid'], 'true');
assert.equal(toast.textContent, 'please complete the highlighted fields.');
assert.equal(step, 1);
first.value = 'Maria'; first.events.input();
assert.equal(first.attributes['aria-invalid'], 'false');
assert.equal(button['aria-disabled'], 'true');
privacy.checked = true; privacy.events.change();
assert.equal(privacy.attributes['aria-invalid'], 'false');
assert.equal(button['aria-disabled'], 'false');
assert.equal(window.AssocMapApplicationValidation.validate(true), true);
console.log('Required fields and privacy acknowledgement block submission until corrected.');
