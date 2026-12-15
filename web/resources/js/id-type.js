// Identify the document family from distinctive printed headings. This is not
// a document authenticity check. A weak or conflicting reading stays unknown.
function matchedIdTypes(text = '') {
    const words = text.toLocaleUpperCase().replace(/[^\p{L}\p{N}]+/gu, ' ').replace(/\s+/g, ' ').trim();
    const matches = [];
    if (/\bPAMBANSANG\b.{0,30}\bPAGKAKA[\p{L}]*\b/u.test(words) ||
        /\bPHILIPPINE\s+IDENTIFICATION\s+CARD\b/u.test(words)) matches.push('national');
    if (/\bLAND\s+TRANSPORTATION\s+OFFICE\b/u.test(words) ||
        /\bDRIVER\s*S?\s+LICEN[CS]E\b/u.test(words)) matches.push('license');
    const voterHeadings = [/\bCOMMISSION\s+ON\s+ELECTIONS\b/u, /\bCOMELEC\b/u, /\bVOTER\s*S?\s+(?:IDENTIFICATION|ID)\b/u];
    if (voterHeadings.some(pattern => pattern.test(words))) matches.push('voter');
    return matches;
}

export function classifyIdType(text = '') {
    const matches = matchedIdTypes(text);
    return matches.length === 1 ? matches[0] : 'unknown';
}

export function compareIdType(selected, detected) {
    const expected = { 'PhilSys ID': 'national', ePhilID: 'national', "Voter's ID": 'voter', "Driver's license": 'license' }[selected];
    if (!expected || detected === 'unknown') return 'unknown';
    return expected === detected ? 'match' : 'mismatch';
}

export const idTypeNames = { national: 'National ID', voter: "voter's ID", license: "driver's license" };

// Retry only an inconclusive heading with a different page segmentation mode.
export async function inspectIdType(worker, image, isCurrent = () => true) {
    await worker.setParameters({ tessedit_pageseg_mode: '3' });
    const firstReading = await worker.recognize(image, {}, { text: true, tsv: true });
    const firstMatches = matchedIdTypes(firstReading.data.text);
    let detected = firstMatches.length === 1 ? firstMatches[0] : 'unknown';
    if (firstMatches.length === 0 && isCurrent()) {
        try {
            await worker.setParameters({ tessedit_pageseg_mode: '11' });
            if (isCurrent()) detected = classifyIdType((await worker.recognize(image)).data.text);
        } catch (_) {
            // The first OCR reading remains useful even if the optional retry fails.
        }
    }
    return { firstReading, detected };
}
