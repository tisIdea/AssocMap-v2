// Checks parsing of labels, dates, and ID-specific text layouts.
import assert from 'node:assert/strict';
import { parseNationalId } from '../resources/js/id-parser.js';
const bilingual = parseNationalId(`Last Name/Apelyido\nSAMPLE\nGiven Names/Mga Pangalan\nMARIA\nMiddle Name/Gitnang Apelyido\nTEST\nDate of Birth/Petsa ng Kapanganakan\nJANUARY 20, 1990`);
assert.deepEqual(bilingual,{last_name:'SAMPLE',first_name:'MARIA',middle_name:'TEST',birth_date:'1990-01-20'});
assert.deepEqual(parseNationalId('Sex/Kasarian: FEMALE'),{sex:'Female'});
assert.deepEqual(parseNationalId(`Sex / Kasarian\nFEMALE [=]`),{sex:'Female'});
assert.deepEqual(parseNationalId(`Sex / Kasarian\nFEMALE OTHER`),{});
assert.deepEqual(parseNationalId(`Kasarian/Sex\nMALE`),{sex:'Male'});
assert.deepEqual(parseNationalId(`Sex\nUNREADABLE`),{});
assert.deepEqual(parseNationalId(`Date of Birth\nFEBRUARY 31 2020`),{});
assert.deepEqual(parseNationalId('kan/Date of Birth\nAPRIL 03, 1998'), {birth_date:'1998-04-03'});
assert.deepEqual(parseNationalId('kan/Date of Birth\n-\nAPRIL 03, 1998'), {birth_date:'1998-04-03'});
assert.deepEqual(parseNationalId('kan/Date of Birth\nExpiry\nAPRIL 03, 1998'), {});
assert.deepEqual(parseNationalId('kan/Date of Birth\n-\nFEBRUARY 31, 1998'), {});
assert.deepEqual(parseNationalId('nakan / Date of Birth\nFEBRUARY 31, 1998'), {});
assert.deepEqual(parseNationalId('Expiry/Date of Birth\nAPRIL 03, 1998'), {});
assert.deepEqual(parseNationalId('REPUBLIC OF THE PHILIPPINES 123456'),{});
assert.deepEqual(parseNationalId(`Apelyido/Last Name\nEXPLORER\nPangalan/Given Name\nDORA\nPanggitnang Apelyido/Middle Name\nD\nPetsa ng Kapanganakan/Date of Birth\n01 January 2000\nKasarian/Sex Civil Status\nFemale Single`, "Voter's ID"), {last_name:'EXPLORER',first_name:'DORA',middle_name:'D',birth_date:'2000-01-01',sex:'Female'});
assert.deepEqual(parseNationalId(`Apelyido/Last Name ZEN\nEXPLORER F\nPanggitnang Apelyido/Middle Name IN jm\nD New`, "Voter's ID"), {});
assert.deepEqual(parseNationalId(`Last Name. First Name. Middle Name\nDELA CRUZ, JOSIE\nDate of Birth\n1990/01/20`, "Driver's license"), {last_name:'DELA CRUZ',first_name:'JOSIE',birth_date:'1990-01-20'});
assert.deepEqual(parseNationalId(`Last Name. First Name. Middle Name\nDELA CRUZ JOSIE`, "Driver's license"), {});
assert.deepEqual(parseNationalId(`Nationality Gender Date of Birth Weight Height\nPHL F 1990/01/20 55 1.70`, "Driver's license"), {birth_date:'1990-01-20',sex:'Female'});
assert.deepEqual(parseNationalId(`Nationality Gender Date of Birth Weight Height\nPHL F M 1990/01/20 55 1.70`, "Driver's license"), {birth_date:'1990-01-20'});
assert.deepEqual(parseNationalId(`Apelyido/Last Name\nDELA CRUZ\nMga Pangalan/Given Names\nJUAN\nGitnang Apelyido/Middle Name\nMARTINEZ\nPetsa ng Kapanganakan/Date of Birth\nJANUARY 01, 1990`, 'ePhilID'), {last_name:'DELA CRUZ',first_name:'JUAN',middle_name:'MARTINEZ',birth_date:'1990-01-01'});
console.log('National ID label, sex, and invalid-date checks passed.');
assert.deepEqual(parseNationalId('Last Name First Name Middle Name: SAMPLE, MARIA, RIVERA\nNationality Sex Date of Birth\nPHL F 1990 / 01 / 20 M', "Driver's license"), {
    last_name:'SAMPLE', first_name:'MARIA', middle_name:'RIVERA', birth_date:'1990-01-20', sex:'Female',
});
