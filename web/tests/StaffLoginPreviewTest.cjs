// Checks that password-free sign-in is limited to development testing.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const events = {}, formEvents = {};
const form = {dataset:{adminUrl:'/admin'}, noValidate:false, addEventListener:(name,callback) => {formEvents[name]=callback;}};
const password = {type:'password', value:''};
const email = {value:''};
const toggle = {hidden:true, addEventListener(){}, querySelector(){return {textContent:''}}, setAttribute(){}};
const document = {getElementById:id=>id==='staff-password'?password:id==='staff-email'?email:toggle,
    querySelector:selector=>({'[data-staff-login]':form,'[data-development-test-mode]':{}}[selector] || null)};
let destination = null;
const window = {AssocMapDevelopmentTesting:{enabled:()=>false}, addEventListener:(name,callback)=>{events[name]=callback;}, location:{assign:url=>{destination=url;}}};
vm.runInNewContext(fs.readFileSync('public/js/staff-login.js','utf8'), {document,window});
assert.equal(form.noValidate,false);
events['assocmap-development-testing-change']({detail:{enabled:true}});
assert.equal(form.noValidate,true);
let prevented=false;
formEvents.submit({preventDefault(){prevented=true;}});
assert.equal(prevented,true);
assert.equal(destination,'/admin');
email.value = 'officer@example.test';
password.value = 'password';
prevented = false;
formEvents.submit({preventDefault(){prevented=true;}});
assert.equal(prevented,false);
email.value = '';
password.value = '';
events['assocmap-development-testing-change']({detail:{enabled:false}});
assert.equal(form.noValidate,false);
prevented=false;
formEvents.submit({preventDefault(){prevented=true;}});
assert.equal(prevented,false);
console.log('Sign-in bypass works only while development testing is enabled.');
