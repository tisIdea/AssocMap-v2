// Checks OCR retries, field conflicts, and supported National ID layouts.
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
assert.equal(calls[0].tessedit_pageseg_mode,'3');
assert.equal(calls[3][0].width,1600);
assert.equal(calls[2].tessedit_pageseg_mode,'11');
const licenseRetry = await readNationalId({
    async setParameters() {},
    async recognize() { return { data: { text: 'Nationality Sex Date of Birth\nPHL F 2000/11/25' } }; },
}, { width: 1000 }, null, {
    side: 'front',
    type: "Driver's license",
    firstReading: { data: { text: 'Last Name, First Name, Middle Name\nSAMPLE, MARIA\nDate of Birth\n2000/11/25' } },
});
assert.equal(licenseRetry.values.sex, 'Female');
const failed = await readNationalId({ async recognize(){ return {data:{text:'Last Name\nSAMPLE'}} }, async setParameters(options){ if (options.tessedit_pageseg_mode === '11') throw Error('retry unavailable') } }, {width:100}, null, {side:'front'});
assert.deepEqual(failed.values, {last_name:'SAMPLE'});
let scans=0;
const cancelled=await readNationalId({async recognize(){scans++;return {data:{text:'Last Name\nSAMPLE'}}},async setParameters(){}}, {width:100}, null, {side:'front',isCurrent:()=>false});
assert.equal(scans,1);
assert.deepEqual(cancelled.values,{last_name:'SAMPLE'});
const backReads = [];
const correctedBack = { width: 1000, height: 630 };
const originalBack = { width: 1200, height: 850 };
const backReading = await readNationalId({
    async setParameters(parameters) { backReads.push(parameters.tessedit_pageseg_mode); },
    async recognize(image, options) {
        backReads.push({ image, options });
        return {
            data: {
                text: image === correctedBack
                    ? 'Date of Birth\n2000/11/25'
                    : 'Given Names\nMARIA\nSex / Kasarian\nFEMALE\nDate of Birth\n2000/11/25',
            },
        };
    },
}, correctedBack, originalBack, { side: 'back', outlineFound: true });
assert.deepEqual(backReading, { values: { sex: 'Female' }, conflicts: [] });
assert.deepEqual(backReads, [
    '11', { image: correctedBack, options: {} },
    '3', { image: originalBack, options: {} },
]);
const readableBack = await readNationalId({
    async setParameters(parameters) { assert.equal(parameters.tessedit_pageseg_mode, '11'); },
    async recognize(image, options) {
        assert.equal(image, correctedBack);
        assert.deepEqual(options, {});
        return { data: { text: '24551600452\nKasarian / Sex\nFemale\nA8B4C1001' } };
    },
}, correctedBack, originalBack, { side: 'back', outlineFound: true });
assert.deepEqual(readableBack, { values: { sex: 'Female' }, conflicts: [] });
const voterCalls=[];
const voterWorker={async recognize(canvas, options){voterCalls.push(options);return {data:{text:`Apelyido/Last Name\nEXPLORER\nPangalan/Given Name\nDORA\nPetsa ng Kapanganakan/Date of Birth\n01 January 2000`}}},async setParameters(){}};
const voter=await readNationalId(voterWorker,{width:1000,height:600},null,{side:'front',type:"Voter's ID",outlineFound:true});
assert.deepEqual(voterCalls[0].rectangle,{left:340,top:168,width:430,height:270});
assert.equal(voter.values.first_name,'DORA');
const header='level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext';
const tsv=[header,'5\t1\t1\t1\t1\t1\t440\t490\t80\t14\t99\tOTHER'].join('\n');
let attempt=0;
const conflictWorker={async recognize(){attempt++;return {data:{text:'Given Names\nMARIA',tsv:attempt===1?tsv:''}}},async setParameters(){}};
const conflict=await readNationalId(conflictWorker,{width:1000,height:1000},null,{side:'front',outlineFound:true,allowSpatial:true});
assert.equal(conflict.values.first_name,undefined,'retry must not restore a conflicting first reading');
assert.ok(conflict.conflicts.includes('first_name'));
const unknownWorker={async recognize(){return {data:{text:'',tsv}}},async setParameters(){}};
const unknown=await readNationalId(unknownWorker,{width:1000,height:1000},null,{side:'front',outlineFound:true});
assert.equal(unknown.values.first_name,undefined,'an unidentified ID must not use PhilSys-specific positions');
let extraScans=0;
const cachedWorker={async recognize(){extraScans++;throw Error('Unexpected duplicate OCR')},async setParameters(){}};
const cached=await readNationalId(cachedWorker,{width:1000,height:1000},null,{side:'front',outlineFound:true,allowSpatial:true,
    firstReading:{data:{text:'Last Name\nSAMPLE\nGiven Names\nMARIA\nDate of Birth\nJANUARY 20 1990'}}});
assert.equal(extraScans,0);
assert.equal(cached.values.first_name,'MARIA');
const digitalTsv=[header,'5\t1\t1\t1\t1\t1\t440\t380\t80\t14\t99\tSAMPLE',
    '5\t1\t1\t1\t2\t1\t440\t490\t80\t14\t99\tMARIA',
    '5\t1\t1\t1\t3\t1\t440\t730\t80\t14\t99\tJANUARY',
    '5\t1\t1\t1\t3\t2\t530\t730\t80\t14\t99\t20,',
    '5\t1\t1\t1\t3\t3\t570\t730\t80\t14\t99\t1990'].join('\n');
const digital=await readNationalId(cachedWorker,{width:1000,height:1000},null,{side:'front',type:'ePhilID',outlineFound:true,allowSpatial:true,firstReading:{data:{text:'',tsv:digitalTsv}}});
assert.equal(digital.values.first_name,'MARIA');
assert.equal(digital.values.birth_date,'1990-01-20');
const framedTsv=digitalTsv.split('\n').map((line,index)=>{if(!index)return line;const columns=line.split('\t');columns[7]=String(Number(columns[7])*.625);columns[9]=String(Number(columns[9])*.625);return columns.join('\t')}).join('\n');
const framed=await readNationalId(cachedWorker,{width:1000,height:625},null,{side:'front',type:'ePhilID',outlineFound:false,allowSpatial:true,firstReading:{data:{text:'Given Names\nMARIA',tsv:framedTsv}}});
assert.equal(framed.values.last_name,'SAMPLE');
const unanchoredWorker={async recognize(){return {data:{text:''}}},async setParameters(){}};
const unanchored=await readNationalId(unanchoredWorker,{width:1000,height:625},null,{side:'front',type:'ePhilID',outlineFound:false,allowSpatial:true,firstReading:{data:{text:'',tsv:framedTsv}}});
assert.deepEqual(unanchored.values,{},'an unaligned digital card needs matching label evidence');
const partialTsv=framedTsv.split('\n').filter(line=>!line.includes('\t730\t') && !line.includes('\t456.25\t')).join('\n');
const retryWorker={async recognize(){return {data:{text:'',tsv:framedTsv}}},async setParameters(){}};
const retryDigital=await readNationalId(retryWorker,{width:1000,height:625},null,{side:'front',type:'ePhilID',outlineFound:false,allowSpatial:true,firstReading:{data:{text:'Given Names\nMARIA',tsv:partialTsv}}});
assert.equal(retryDigital.values.birth_date,'1990-01-20','retry can recover a missed aligned date');
console.log('Multiple OCR passes, conflicting readings, retry failure, and cancellation passed.');
