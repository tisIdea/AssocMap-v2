const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('public/js/public-application.js', 'utf8');
const suffixSelect = { value: '', disabled: false, addEventListener() {} };
const customSuffix = {};
const customSuffixLabel = {};
const ageMessage = {};
const birthDate = {
    value: '',
    dataset: { minimumAge: '18' },
    addEventListener() {},
    setCustomValidity(error) { this.error = error; },
};
const fields = {
    '[data-ocr-field="suffix"]': suffixSelect,
    '[name="suffix_other"]': customSuffix,
    '[data-suffix-other-label]': customSuffixLabel,
    '[data-ocr-field="birth_date"]': birthDate,
    '#application-age': ageMessage,
};
const context = {
    document: { querySelector: selector => fields[selector] },
    Date: class extends Date {
        constructor() { super('2026-12-16T16:01:00Z'); }
    },
};
const start = source.indexOf('const suffixSelect');
const end = source.indexOf('// Connect this page to the shared switch:', start);
assert.ok(start >= 0 && end > start);
vm.runInNewContext(source.slice(start, end), context);

birthDate.value = '2008-12-17';
context.updateBirthDate();
assert.equal(ageMessage.textContent, 'Age: 18 years.');
assert.equal(birthDate.error, '');
birthDate.value = '2008-12-18';
context.updateBirthDate();
assert.equal(ageMessage.textContent, 'Age: 17 years. You must be at least 18 to apply.');
assert.match(birthDate.error, /at least 18/);
birthDate.value = '2026-12-18';
context.updateBirthDate();
assert.match(birthDate.error, /future/);

suffixSelect.value = 'other';
context.updateCustomSuffix();
assert.equal(customSuffixLabel.hidden, false);
assert.equal(customSuffix.required, true);
assert.equal(customSuffix.disabled, false);
suffixSelect.value = 'Jr.';
context.updateCustomSuffix();
assert.equal(customSuffixLabel.hidden, true);
assert.equal(customSuffix.required, false);
assert.equal(customSuffix.disabled, true);

console.log('Manila age cutoff and optional custom suffix checks passed.');
