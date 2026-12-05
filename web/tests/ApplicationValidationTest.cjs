// Checks application validation behavior.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
const deployedScript = path.join(__dirname, '../public/js/public-application.js');
const source = fs.readFileSync(fs.existsSync(deployedScript) ? deployedScript : path.join(__dirname, 'public-application.js'), 'utf8');
const read = name => source.match(new RegExp(`function ${name}\\([^]*?\\n}`))[0];
const rsbsa = { value: '', setAttribute() {} };
const inputs = ['Municipality *', 'Barangay *', 'Sitio or street address *'].map(label => ({ value: 'Cebu', dataset: {label} }));
const context = {
  rsbsa, rsbsaError: { hidden: true }, fishrInput: { value: '', setAttribute() {} }, fishrError: { hidden: true }, mobile: { value: '09123456789' }, email: { value: '', validity: { valid: true } }, reason: { value: '' }, fishingActivity: {value: ''}, otherActivity: {value: ''}, wordCount: value => value.trim() ? value.trim().split(/\s+/u).length : 0,
  document: { querySelectorAll: () => inputs, querySelector: selector => selector === '[data-livelihood]' ? { value: 'Fishing' } : { value: '' } }
};
vm.createContext(context);
vm.runInContext(`${read('formatRsbsa')}\n${read('validateRsbsa')}\n${read('validateFishr')}\n${read('validateContact')}\nthis.api = {formatRsbsa, validateRsbsa, validateFishr, validateContact}`, context);
assert.equal(context.api.formatRsbsa('012803006000001'), '01-28-03-006-000001');
assert.equal(context.api.formatRsbsa('01-28-03-006-000001999'), '01-28-03-006-000001');
assert.equal(context.api.formatRsbsa('01-2'), '01-2');
rsbsa.value='01-28-03-006-000001'; assert.equal(context.api.validateRsbsa(),true);
rsbsa.value='01-28'; assert.equal(context.api.validateRsbsa(),false);
context.fishrInput.value='CEB-01-A-2005-000001'; assert.equal(context.api.validateFishr(),true);
context.fishrInput.value='CEB-01-A-2005-00001'; assert.equal(context.api.validateFishr(),false);
context.fishrInput.value='CEB-01-A-2005-0000012'; assert.equal(context.api.validateFishr(),false);
context.fishrInput.value=''; assert.equal(context.api.validateFishr(),true);
rsbsa.value=''; assert.equal(context.api.validateContact(),'');
context.mobile.value='123'; assert.match(context.api.validateContact(),/Philippine mobile/);
context.mobile.value='09123456789'; inputs[0].value='  '; assert.match(context.api.validateContact(),/municipality/);
console.log('Field formatting and validation checks passed.');
