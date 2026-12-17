// Exercises file capture, camera interactions, and image cleanup.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/js/id-capture.js','utf8');
function el(){return {hidden:true,disabled:false,value:'',textContent:'',files:[],handlers:{},dataset:{},attrs:{},addEventListener(n,f){this.handlers[n]=f},append(child){this.child=child},setAttribute(n,v){this.attrs[n]=v},removeAttribute(n){delete this[n]},fire(n,e={}){return this.handlers[n]?.(e)}}}
function setup(getUserMedia){
 const names=['#applicant-id','[data-id-preview]','[data-id-status]','[data-id-side-summary]','[data-id-camera-panel]','[data-id-video]','[data-id-camera-open]','[data-id-snapshot]','[data-id-camera-cancel]','[data-clear-id]','[data-id-side-selector]','[data-id-empty]','[data-id-preview-panel]','[data-id-prompt]','[data-id-preview-label]','[data-id-camera-label]','[data-id-file-label]','[data-id-art]','[data-id-art-title]','[data-id-actions]','[data-id-empty-actions]','[data-id-preview-actions]','[data-id-side-state="front"]','[data-id-side-state="back"]','[data-id-side-label="front"]','[data-id-side-label="back"]'];
 const els=Object.fromEntries(names.map(x=>[x,el()]));const front=el(),back=el(),type=el(),hint=el(),next=el();front.dataset.idSideButton='front';back.dataset.idSideButton='back';next.dataset.nextStep='2';
 Object.defineProperty(type, 'selectedOptions', { get() {
     const requiresBack = ['PhilSys ID', "Driver's license", "Voter's ID"].includes(this.value);
     return [{ dataset: { requiresBack: String(requiresBack) } }];
 } });
 const root={hidden:true,dataset:{idSide:'front'},querySelector:s=>els[s],querySelectorAll:()=>[front,back]};const revoked=[];let id=0;
 const document={querySelector:s=>s==='[data-id-capture]'?root:s==='[data-id-type-hint]'?hint:type,querySelectorAll:()=>[next],createElement:()=>({getContext:()=>({drawImage(){}}),toBlob:cb=>cb({type:'image/jpeg',size:100})})};
 const window={events:[],addEventListener(){},dispatchEvent(e){this.events.push(e)}};const URL={createObjectURL(){return `blob:${++id}`},revokeObjectURL(u){revoked.push(u)}};class E{constructor(type,o={}){this.type=type;this.detail=o.detail}}
 vm.runInNewContext(source,{document,window,navigator:{mediaDevices:{getUserMedia}},URL,Event:E,CustomEvent:E});return {els,front,back,type,hint,root,window,revoked};
}
(async()=>{const t=setup(async()=>({getTracks:()=>[{stop(){}}]})),e=t.els;
 t.type.value='PhilSys ID';t.type.fire('change');assert.equal(t.root.hidden,false);assert.equal(e['[data-id-side-selector]'].hidden,false);
 assert.equal(t.window.AssocMapIdCapture.missingRequiredSide(), 'front');
 const frontFile={type:'image/png',size:100};e['#applicant-id'].files=[frontFile];e['#applicant-id'].fire('change');assert.equal(t.window.AssocMapIdCapture.image('front'),frontFile);
 assert.equal(t.window.AssocMapIdCapture.missingRequiredSide(), 'back');
 assert.equal(t.window.events.some(event => event.type === 'id-capture-image'), false, 'Wait for the back before scanning the front');
 assert.match(e['[data-id-status]'].textContent, /Add the back/);
 t.back.fire('click');e['#applicant-id'].files=[{type:'image/png',size:100}];e['#applicant-id'].fire('change');assert.match(e['[data-id-side-summary]'].textContent,/Front: added · Back: added/);
 assert.equal(t.window.AssocMapIdCapture.missingRequiredSide(), null);
 assert.deepEqual(t.window.events.filter(event => event.type === 'id-capture-image').map(event => event.detail.side), ['front', 'back']);
 t.front.fire('click');assert.equal(e['[data-id-preview]'].src,'blob:1');t.type.value='Philippine passport';t.type.fire('change');assert.equal(t.window.AssocMapIdCapture.image('front'),null);assert.equal(t.window.AssocMapIdCapture.image('back'),null);assert.equal(e['[data-id-side-selector]'].hidden,true);assert.equal(e['[data-id-art]'].dataset.idArt,'passport');assert.equal(e['[data-id-prompt]'].textContent,'Add passport data page');assert.equal(e['[data-id-preview-panel]'].hidden,true);assert.deepEqual(t.revoked,['blob:1','blob:2']);
 for(const value of ['UMID','Other accepted government ID','ePhilID']){t.type.value=value;t.type.fire('change');assert.equal(e['[data-id-side-selector]'].hidden,true,value)}
 t.window.events.length = 0;
 e['#applicant-id'].files=[frontFile];e['#applicant-id'].fire('change');
 assert.equal(t.window.AssocMapIdCapture.missingRequiredSide(), null, 'Digital ID uses one image');
 assert.deepEqual(t.window.events.filter(event => event.type === 'id-capture-image').map(event => event.detail.side), ['front']);
 t.type.value="Voter's ID";t.type.fire('change');assert.equal(e['[data-id-side-selector]'].hidden,false);
 t.type.value="Driver's license";t.type.fire('change');assert.equal(e['[data-id-side-selector]'].hidden,false);
 t.type.value='';t.type.fire('change');assert.equal(t.root.hidden,true);assert.equal(t.hint.hidden,false);
 let stopped=0;
 const camera=setup(async()=>({getTracks:()=>[{stop(){stopped++}}]})),c=camera.els;
 camera.type.value='PhilSys ID';camera.type.fire('change');
 c['[data-id-video]'].videoWidth=1920;c['[data-id-video]'].videoHeight=1080;
 await c['[data-id-camera-open]'].fire('click');
 assert.equal(c['[data-id-camera-panel]'].hidden,false);
 c['[data-id-snapshot]'].fire('click');
 assert.equal(stopped,1,'camera stream is stopped after capturing');
 assert.equal(camera.window.events.some(event => event.type === 'id-capture-image'), false, 'Wait for the back after a camera capture');
 camera.back.fire('click');
 c['#applicant-id'].files = [frontFile];
 c['#applicant-id'].fire('change');
 const captured=camera.window.events.find(event=>event.type==='id-capture-image');
 assert.equal(captured.detail.side,'front');
 assert.equal(captured.detail.blob.type,'image/jpeg');
 camera.window.events.length = 0;
 c['[data-clear-id]'].fire('click');
 assert.deepEqual(camera.window.events.filter(event => event.type === 'id-capture-clear').map(event => event.detail.side), ['front', 'back'], 'Clearing a required photo cancels both scans');
 assert.equal(camera.window.AssocMapIdCapture.missingRequiredSide(), 'back');
 c['#applicant-id'].files = [frontFile];
 c['#applicant-id'].fire('change');
 assert.deepEqual(camera.window.events.filter(event => event.type === 'id-capture-image').map(event => event.detail.side), ['front', 'back'], 'Adding the missing side restarts reading');
 assert.equal(c['[data-id-camera-panel]'].hidden,true);
 const backFirst = setup();
 backFirst.type.value = "Driver's license";
 backFirst.type.fire('change');
 backFirst.back.fire('click');
 backFirst.els['#applicant-id'].files = [frontFile];
 backFirst.els['#applicant-id'].fire('change');
 assert.equal(backFirst.window.events.some(event => event.type === 'id-capture-image'), false, 'Wait for the front if the back was added first');
 assert.match(backFirst.els['[data-id-status]'].textContent, /Add the front/);
 backFirst.front.fire('click');
 backFirst.els['#applicant-id'].files = [frontFile];
 backFirst.els['#applicant-id'].fire('change');
 assert.deepEqual(backFirst.window.events.filter(event => event.type === 'id-capture-image').map(event => event.detail.side), ['front', 'back']);
 const denied=setup(async()=>{const error=new Error();error.name='NotAllowedError';throw error});
 denied.type.value='PhilSys ID';denied.type.fire('change');
 await denied.els['[data-id-camera-open]'].fire('click');
 assert.match(denied.els['[data-id-status]'].textContent,/permission was denied/i);
 console.log('Uploads, camera snapshots, permission errors, switching and image cleanup passed.');
})().catch(e=>{console.error(e);process.exitCode=1});
