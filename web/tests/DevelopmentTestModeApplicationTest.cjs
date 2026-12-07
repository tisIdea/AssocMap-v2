// Checks application submission controls when development testing changes.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/js/public-application.js', 'utf8');
const start = source.indexOf('// Only a rendered local control');
const end = source.indexOf('const testSubmitDialog', start);
assert.ok(start >= 0 && end > start);
function setup(hasLocalControl) {
    const control = hasLocalControl ? {} : null;
    const normal = {hidden: false}, message = {hidden: false}, preview = {hidden: true}, validationMessage = {hidden: false};
    const elements = {'[data-development-test-mode]': control, '[data-normal-submit]':normal, '[data-normal-submit-message]':message, '[data-preview-submit]':preview};
    const listeners = {};
    const document = {querySelector: selector => elements[selector] ?? null};
    const window = {AssocMapDevelopmentTesting:{enabled:()=>true},addEventListener:(name,fn)=>{listeners[name]=fn;}};
    vm.runInNewContext(source.slice(start,end),{document,window,validationMessage});
    return {normal,message,preview,listeners};
}
const production = setup(false);
assert.equal(production.normal.hidden,false);
assert.equal(production.preview.hidden,true);
assert.equal(production.listeners['assocmap-development-testing-change'],undefined);
const local = setup(true);
assert.equal(local.normal.hidden,true);
assert.equal(local.preview.hidden,false);
local.listeners['assocmap-development-testing-change']({detail:{enabled:false}});
assert.equal(local.normal.hidden,false);
assert.equal(local.preview.hidden,true);
console.log('Test mode exposes a simulated submission.');
