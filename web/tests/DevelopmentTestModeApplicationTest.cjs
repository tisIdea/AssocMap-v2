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
    const fields = [{disabled:true, value:'Manual correction'}, {disabled:true, value:''}];
    const document = {querySelector: selector => elements[selector] ?? null, querySelectorAll: () => fields};
    const window = {AssocMapDevelopmentTesting:{enabled:()=>true},addEventListener:(name,fn)=>{listeners[name]=fn;}};
    vm.runInNewContext(source.slice(start,end),{document,window,validationMessage,updateCustomSuffix(){},updateBirthDate(){}});
    return {normal,message,preview,listeners,fields};
}
const production = setup(false);
assert.equal(production.normal.hidden,false);
assert.equal(production.preview.hidden,true);
assert.equal(production.listeners['assocmap-development-testing-change'],undefined);
assert.equal(production.fields[0].disabled,true);
production.listeners['id-front-scan-complete']();
assert.equal(production.fields[0].disabled,false);
production.listeners['id-capture-clear']({detail:{side:'back'}});
assert.equal(production.fields[0].disabled,false);
production.listeners['id-capture-clear']({detail:{side:'front'}});
assert.equal(production.fields[0].disabled,true);
assert.equal(production.fields[0].value,'Manual correction');
const local = setup(true);
assert.equal(local.normal.hidden,true);
assert.equal(local.preview.hidden,false);
assert.equal(local.preview.disabled,false);
assert.equal(local.fields[0].disabled,false);
local.listeners['assocmap-development-testing-change']({detail:{enabled:false}});
assert.equal(local.normal.hidden,false);
assert.equal(local.preview.hidden,true);
assert.equal(local.preview.disabled,true);
assert.equal(local.fields[0].disabled,true);
local.listeners['assocmap-development-testing-change']({detail:{enabled:true}});
assert.equal(local.preview.disabled,false);
assert.equal(local.fields[0].disabled,false);
const dialogSource = source.slice(source.indexOf('const testSubmitDialog'), source.indexOf("document.querySelector('[data-test-copy-receipt]')"));
const handlers = {};
const dialog = { shown: false, showModal() { this.shown = true; }, close() { this.shown = false; } };
const receipt = { shown: false, showModal() { this.shown = true; } };
const error = { textContent: '' };
const dialogElements = {
    '#test-submit-dialog': dialog, '#test-receipt-dialog': receipt,
    '[data-preview-submit]': { addEventListener: (_, fn) => { handlers.preview = fn; } },
    '[data-test-submit-back]': { addEventListener: (_, fn) => { handlers.back = fn; } },
    '[data-test-confirm]': { addEventListener: (_, fn) => { handlers.confirm = fn; } },
    '[data-test-preview-error]': error,
};
const dialogDocument = { querySelector: selector => dialogElements[selector] ?? null };
let populated = false;
const dialogWindow = {
    AssocMapApplicationValidation: { validate: () => { throw new Error('Test mode must not require completed fields'); } },
    AssocMapDevelopmentApplicationPreview: { create: () => ({ application: {} }) },
    AssocMapApplicationReceipt: { populate: () => { populated = true; } },
};
const context = { document: dialogDocument, window: dialogWindow, testMode: true };
vm.runInNewContext(dialogSource, context);
handlers.preview();
assert.equal(dialog.shown, true);
handlers.confirm();
assert.equal(receipt.shown, true);
assert.equal(populated, true);
context.testMode = false;
receipt.shown = false;
handlers.confirm();
assert.equal(receipt.shown, false);
console.log('Test mode exposes a simulated submission.');
