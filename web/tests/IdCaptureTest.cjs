const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/js/id-capture.js','utf8');
function el(){return {hidden:true,disabled:false,value:'',textContent:'',files:[],handlers:{},dataset:{},attrs:{},addEventListener(n,f){this.handlers[n]=f},append(child){this.child=child},setAttribute(n,v){this.attrs[n]=v},removeAttribute(n){delete this[n]},fire(n,e={}){return this.handlers[n]?.(e)}}}
function setup(getUserMedia){
 const names=['#applicant-id','[data-id-preview]','[data-id-status]','[data-id-side-summary]','[data-id-camera-panel]','[data-id-video]','[data-id-camera-open]','[data-id-snapshot]','[data-id-camera-cancel]','[data-clear-id]','[data-id-side-selector]','[data-id-empty]','[data-id-preview-panel]','[data-id-prompt]','[data-id-preview-label]','[data-id-camera-label]','[data-id-file-label]','[data-id-art]','[data-id-art-title]','[data-id-actions]','[data-id-empty-actions]','[data-id-preview-actions]','[data-id-side-state="front"]','[data-id-side-state="back"]','[data-id-side-label="front"]','[data-id-side-label="back"]'];
 const els=Object.fromEntries(names.map(x=>[x,el()]));const front=el(),back=el(),type=el(),hint=el(),next=el();front.dataset.idSideButton='front';back.dataset.idSideButton='back';next.dataset.nextStep='2';
 const root={hidden:true,dataset:{idSide:'front'},querySelector:s=>els[s],querySelectorAll:()=>[front,back]};const revoked=[];let id=0;
 const document={querySelector:s=>s==='[data-id-capture]'?root:s==='[data-id-type-hint]'?hint:type,querySelectorAll:()=>[next],createElement:()=>({getContext:()=>({drawImage(){}}),toBlob:cb=>cb({type:'image/jpeg',size:100})})};
 const window={events:[],addEventListener(){},dispatchEvent(e){this.events.push(e)}};const URL={createObjectURL(){return `blob:${++id}`},revokeObjectURL(u){revoked.push(u)}};class E{constructor(type,o={}){this.type=type;this.detail=o.detail}}
 vm.runInNewContext(source,{document,window,navigator:{mediaDevices:{getUserMedia}},URL,Event:E,CustomEvent:E});return {els,front,back,type,hint,root,window,revoked};
}
(async()=>{const t=setup(async()=>({getTracks:()=>[{stop(){}}]})),e=t.els;
 t.type.value='PhilSys ID';t.type.fire('change');assert.equal(t.root.hidden,false);assert.equal(e['[data-id-side-selector]'].hidden,false);
 e['#applicant-id'].files=[{type:'image/png',size:100}];e['#applicant-id'].fire('change');t.back.fire('click');e['#applicant-id'].files=[{type:'image/png',size:100}];e['#applicant-id'].fire('change');assert.match(e['[data-id-side-summary]'].textContent,/Front: added · Back: added/);
 t.front.fire('click');assert.equal(e['[data-id-preview]'].src,'blob:1');t.type.value='Philippine passport';t.type.fire('change');assert.equal(e['[data-id-side-selector]'].hidden,true);assert.equal(e['[data-id-art]'].dataset.idArt,'passport');assert.equal(e['[data-id-prompt]'].textContent,'Add passport data page');assert.equal(e['[data-id-preview-panel]'].hidden,true);assert.deepEqual(t.revoked,['blob:1','blob:2']);
 for(const value of ['UMID',"Voter's ID",'Other accepted government ID','ePhilID']){t.type.value=value;t.type.fire('change');assert.equal(e['[data-id-side-selector]'].hidden,true,value)}
 t.type.value="Driver's license";t.type.fire('change');assert.equal(e['[data-id-side-selector]'].hidden,false);
 t.type.value='';t.type.fire('change');assert.equal(t.root.hidden,true);assert.equal(t.hint.hidden,false);
 console.log('ID-specific sides, switching, image cleanup and passport state passed.');
})().catch(e=>{console.error(e);process.exitCode=1});
