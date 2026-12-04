import { parseNationalId } from './id-parser.js';

// Disagreeing OCR readings are left empty rather than guessed.
export function mergeIdReadings(first, second) {
    const values = {};
    const conflicts = [];
    const normalize = value => value.trim().replace(/\s+/g, ' ').toLocaleUpperCase();
    for (const name of new Set([...Object.keys(first), ...Object.keys(second)])) {
        const a = first[name];
        const b = second[name];
        if (a && b && normalize(a) !== normalize(b)) conflicts.push(name);
        else if (a || b) values[name] = a || b;
    }
    return { values, conflicts };
}

// Retry sparse text on the original frame only when the first reading missed key fields.
export async function readNationalId(worker, primary, original, options = {}) {
    const { side, outlineFound, isCurrent = () => true } = options;
    const firstOptions = side === 'back' && outlineFound
        ? { rectangle: { left: 0, top: 0, width: Math.floor(primary.width * .68), height: primary.height } }
        : {};
    const first = parseNationalId((await worker.recognize(primary, firstOptions)).data.text);
    const required = side === 'back' ? ['sex'] : ['first_name', 'last_name', 'birth_date'];
    if (!isCurrent() || required.every(name => first[name])) return { values: first, conflicts: [] };
    try {
        await worker.setParameters({ tessedit_pageseg_mode: '11' });
        if (!isCurrent()) return { values: {}, conflicts: [] };
        const second = parseNationalId((await worker.recognize(original || primary)).data.text);
        if (!isCurrent()) return { values: {}, conflicts: [] };
        return mergeIdReadings(first, second);
    } catch (_) {
        // A failed optional retry must not discard a successful first reading.
        return { values: first, conflicts: [] };
    }
}
