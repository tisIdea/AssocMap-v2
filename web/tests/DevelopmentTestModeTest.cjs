// Checks the shared test switch, its saved state, and its draggable position.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('public/js/development-test-mode.js', 'utf8');
const saved = new Map([['assocmap-local-test-mode', 'on']]);
function page() {
    const handlers = {};
    const label = { textContent: '' };
    const button = { attributes:{}, querySelector:()=>label, setAttribute(key,value){this.attributes[key]=value;}, addEventListener(name,fn){handlers[`toggle:${name}`]=fn;} };
    const move = { addEventListener(name,fn){handlers[`move:${name}`]=fn;}, setPointerCapture(){} };
    const panel = {offsetWidth:180,offsetHeight:44,style:{},getBoundingClientRect(){return {left:Number.parseFloat(this.style.left)||10,top:Number.parseFloat(this.style.top)||10}}};
    const window = {innerWidth:400,innerHeight:700,events:[],addEventListener(name,fn){handlers[`window:${name}`]=fn;},dispatchEvent(event){this.events.push(event);}};
    const document = {querySelector(selector){return ({'[data-development-test-mode]':button,'.development-test-panel':panel,'[data-development-test-move]':move,'meta[name="development-testing-url"]':{content:'/_development/testing'},'meta[name="csrf-token"]':{content:'csrf'}})[selector];}};
    const sessionStorage = {getItem:key=>saved.get(key)??null,setItem:(key,value)=>saved.set(key,value)};
    class CustomEvent {constructor(type,options){this.type=type;this.detail=options.detail;}}
    const fetch = async () => ({ok:true});
    vm.runInNewContext(source,{window,document,sessionStorage,CustomEvent,fetch});
    return {window,button,label,move,panel,handlers};
}
(async () => {
const first=page();
await new Promise(resolve => setImmediate(resolve));
assert.equal(first.window.AssocMapDevelopmentTesting.enabled(),true);
assert.equal(first.label.textContent,'Development testing: On');
await first.handlers['toggle:click']();
assert.equal(saved.get('assocmap-local-test-mode'),'off');
assert.equal(first.window.events[0].type,'assocmap-development-testing-change');
first.handlers['move:pointerdown']({button:0,pointerId:1,clientX:20,clientY:20,preventDefault(){}});
first.handlers['move:pointermove']({pointerId:1,clientX:999,clientY:999});
first.handlers['move:pointerup']({pointerId:1});
assert.equal(first.panel.style.left,'220px');
assert.equal(first.panel.style.top,'656px');
const second=page();
assert.equal(second.window.AssocMapDevelopmentTesting.enabled(),false);
assert.equal(second.panel.style.left,'220px');
second.handlers['move:keydown']({key:'ArrowLeft',preventDefault(){}});
assert.equal(second.panel.style.left,'200px');
console.log('Development testing setting, movement, and cross-page session passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
