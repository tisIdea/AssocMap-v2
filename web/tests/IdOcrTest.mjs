import assert from 'node:assert/strict';
import { mergeIdReadings, readNationalId } from '../resources/js/id-ocr.js';

assert.deepEqual(mergeIdReadings({first_name:'MARIA',last_name:'SAMPLE'}, {first_name:'Maria',last_name:'SAMPLO',birth_date:'1990-01-20'}), {
    values:{first_name:'MARIA',birth_date:'1990-01-20'}, conflicts:['last_name'],
});
const responses = [
    'Last Name\nSAMPLE',
    'Last Name\nSAMPLE\nGiven Names\nMARIA\nDate of Birth\nJANUARY 20, 1990',
];
const calls = [];
const worker = { async recognize(canvas, options) { calls.push([canvas, options]); return { data:{ text:responses.shift() } }; },
    async setParameters(options) { calls.push(options); } };
const result = await readNationalId(worker, {width:1200}, {width:1600}, {side:'front',outlineFound:true});
assert.deepEqual(result.values, {last_name:'SAMPLE',first_name:'MARIA',birth_date:'1990-01-20'});
assert.equal(calls[2][0].width,1600);
assert.equal(calls[1].tessedit_pageseg_mode,'11');
const failed = await readNationalId({ async recognize(){ return {data:{text:'Last Name\nSAMPLE'}} }, async setParameters(){ throw Error('retry unavailable') } }, {width:100}, null, {side:'front'});
assert.deepEqual(failed.values, {last_name:'SAMPLE'});
let scans=0;
const cancelled=await readNationalId({async recognize(){scans++;return {data:{text:'Last Name\nSAMPLE'}}},async setParameters(){}}, {width:100}, null, {side:'front',isCurrent:()=>false});
assert.equal(scans,1);
assert.deepEqual(cancelled.values,{last_name:'SAMPLE'});
console.log('Multiple OCR passes, conflicting readings, retry failure, and cancellation passed.');
