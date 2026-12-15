// Checks confidence and ambiguity handling for aligned National ID fields.
import assert from 'node:assert/strict';
import { readPhilSysRegions } from '../resources/js/id-spatial.js';

const header = 'level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext';
const word = (line, x, y, value, confidence = 95) => `5\t1\t1\t1\t${line}\t1\t${x}\t${y}\t80\t14\t${confidence}\t${value}`;
const tsv = [header, word(1, 440, 380, 'SAMPLE'), word(2, 440, 490, 'MARIA'), word(3, 440, 630, 'TEST'),
    word(4, 440, 730, 'JANUARY'), word(4, 530, 730, '20,'), word(4, 570, 730, '1990')].join('\n');
assert.deepEqual(readPhilSysRegions(tsv, 1000, 1000), {
    last_name:'SAMPLE', first_name:'MARIA', middle_name:'TEST', birth_date:'1990-01-20',
});
const ambiguous = [header, word(1, 440, 380, 'SAMPLE'), word(2, 440, 400, 'OTHER'), word(3, 440, 490, 'NOISE', 20)].join('\n');
assert.deepEqual(readPhilSysRegions(ambiguous, 1000, 1000), {});
assert.deepEqual(readPhilSysRegions('', 1000, 1000), {});
console.log('Aligned PhilSys region reading rejects low-confidence and ambiguous lines.');
