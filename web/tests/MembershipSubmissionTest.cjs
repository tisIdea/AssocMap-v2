// Checks association selection, ID checks, and application submission behavior.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

(async () => {
    const listeners = {};
    const button = {dataset:{submissionUrl:'/application'}, addEventListener:(event, callback) => { listeners[event] = callback; }};
    const association = {dataset:{associationsUrl:'/application/associations'}, value:'4', replaceChildren(){}, add(){}};
    const status = {textContent:''}, associationStatus = {textContent:''};
    const confirmDialog = {showModal(){}, close(){}};
    const receiptDialog = {showModal(){}, close(){}};
    const confirmButton = {addEventListener:(event, callback) => { listeners.confirm = callback; }};
    const values = {
        '[data-id-type]':'PhilSys ID', '[data-ocr-field="first_name"]':'Maria', '[data-ocr-field="last_name"]':'Sample',
        '[data-ocr-field="birth_date"]':'1990-01-01', '[data-ocr-field="sex"]':'Female', '[name="mobile"]':'09123456789',
        '[data-label="Municipality *"]':'Town', '[data-label="Barangay *"]':'Village',
        '[data-label="Sitio or street address *"]':'Road', '[data-livelihood]':'Fishing', 'input[name="_token"]':'csrf',
    };
    const elements = {'[data-association]':association, '[data-normal-submit]':button,
        '[data-normal-submit-message]':status, '[data-association-status]':associationStatus,
        '[data-privacy-check]':{checked:true}, '[data-development-test-mode]':{}, '[data-id-capture]':{dataset:{idTypeCheck:'mismatch'}},
        '#submission-confirm-dialog':confirmDialog, '#submission-receipt-dialog':receiptDialog,
        '[data-confirm-submission]':confirmButton, '[data-receipt-tracking]':{},
        '[data-receipt-status]':{}, '[data-receipt-association]':{}, '[data-receipt-date]':{}};
    for (const [selector, value] of Object.entries(values)) elements[selector] = {value};
    const document = {querySelector: selector => elements[selector] || null, querySelectorAll: () => []};
    const events = {};
    const window = {AssocMapDevelopmentTesting:{enabled:()=>false}, AssocMapApplicationValidation:{validate:()=>true,onChange:()=>{}}, addEventListener:(name, callback) => {events[name]=callback;}};
    const photos = { front: new Blob(['front'], { type: 'image/png' }), back: null };
    window.AssocMapIdCapture = {
        image: side => photos[side],
        missingRequiredSide: () => photos.back ? null : 'back',
    };
    let posted;
    const fetch = async (url, options) => {
        if (url.endsWith('/associations')) return {ok:true, json:async()=>[{id:4,name:'Association'}]};
        posted = options;
        return {ok:true, json:async()=>({tracking_number:'AM-MS-20261207-000001-0123456789ABCDEF0123456789ABCDEF',status:'submitted',association:'Example Association',submitted_at:'2026-11-19T18:00:00Z'})};
    };
    vm.runInNewContext(fs.readFileSync('public/js/application-receipt.js','utf8'), {document,window,Intl,Date});
    vm.runInNewContext(fs.readFileSync('public/js/membership-submission.js','utf8'), {document,window,fetch,FormData,Option:class {}});
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(button.disabled, false);
    events['assocmap-development-testing-change']({detail:{enabled:true}});
    assert.equal(button.disabled, true);
    assert.equal(button.textContent, 'Submission unavailable');
    events['assocmap-development-testing-change']({detail:{enabled:false}});
    await new Promise(resolve => setImmediate(resolve));
    await listeners.click();
    await listeners.confirm();
    assert.equal(posted,undefined);
    assert.match(status.textContent,/back of your ID/);
    photos.back = new Blob(['back'], { type: 'image/png' });
    await listeners.click();
    await listeners.confirm();
    assert.equal(posted,undefined);
    assert.match(status.textContent,/does not match/);
    elements['[data-id-capture]'].dataset.idTypeCheck='pending';
    await listeners.click();
    await listeners.confirm();
    assert.equal(posted,undefined);
    assert.match(status.textContent,/wait/);
    elements['[data-id-capture]'].dataset.idTypeCheck='match';
    await listeners.click();
    await listeners.confirm();
    assert.equal(posted.body.get('association_id'), '4');
    assert.equal(posted.body.get('first_name'), 'Maria');
    assert.equal(posted.body.get('id_front').name, 'valid-id-front.png');
    assert.equal(posted.body.get('id_back').name, 'valid-id-back.png');
    assert.equal(posted.body.has('id_image'), false);
    assert.equal(posted.headers['X-CSRF-TOKEN'], 'csrf');
    assert.equal(elements['[data-receipt-tracking]'].textContent, 'AM-MS-20261207-000001-0123456789ABCDEF0123456789ABCDEF');
    assert.equal(elements['[data-receipt-status]'].textContent, 'Submitted');
    assert.equal(elements['[data-receipt-association]'].textContent, 'Example Association');
    assert.equal(elements['[data-receipt-date]'].textContent, 'November 20, 2026 at 2:00 AM (Philippine time)');
    assert.equal(button.disabled, true);
    console.log('Standalone association selection, test-mode restriction and submission passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
