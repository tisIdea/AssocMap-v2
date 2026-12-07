// Checks ID-family detection and conservative handling of unclear text.
import assert from 'node:assert/strict';
import { classifyIdType, compareIdType, inspectIdType } from '../resources/js/id-type.js';

assert.equal(classifyIdType('REPUBLIKA NG PILIPINAS\nPAMBANSANG PAGKAKAKILANLAN\nPhilippine Identification Card'), 'national');
assert.equal(classifyIdType('Republic of the Philippines\nCOMMISSION ON ELECTIONS\nLast Name'), 'voter');
assert.equal(classifyIdType("LAND TRANSPORTATION OFFICE\nNON-PROFESSIONAL DRIVER'S LICENSE"), 'license');
assert.equal(classifyIdType('Name\nDate of Birth\nAddress'), 'unknown');
assert.equal(classifyIdType('COMMISSION ON ELECTIONS\nLAND TRANSPORTATION OFFICE'), 'unknown');
assert.equal(compareIdType('PhilSys ID', 'national'), 'match');
assert.equal(compareIdType('ePhilID', 'national'), 'match');
assert.equal(compareIdType("Voter's ID", 'national'), 'mismatch');
assert.equal(compareIdType("Driver's license", 'voter'), 'mismatch');
assert.equal(compareIdType('PhilSys ID', 'unknown'), 'unknown');
const modes=[], responses=['unclear image','COMMISSION ON ELECTIONS'];
const worker={async setParameters(options){modes.push(options.tessedit_pageseg_mode)},async recognize(){return {data:{text:responses.shift()}}}};
const retried=await inspectIdType(worker,{});
assert.equal(retried.detected,'voter');
assert.deepEqual(modes,['3','11']);
const interrupted={async setParameters(){},async recognize(){return {data:{text:'unclear image'}}}};
assert.equal((await inspectIdType(interrupted,{},()=>false)).detected,'unknown');
let ambiguousScans=0;
const ambiguous={async setParameters(){},async recognize(){ambiguousScans++;return {data:{text:'COMMISSION ON ELECTIONS LAND TRANSPORTATION OFFICE'}}}};
assert.equal((await inspectIdType(ambiguous,{})).detected,'unknown');
assert.equal(ambiguousScans,1,'conflicting type evidence must not be overridden by a retry');
console.log('Distinctive ID headings, mismatches, uncertain images, and National ID variants passed.');
