import { parseNationalId } from './id-parser.js';
import { readPhilSysRegions } from './id-spatial.js';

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

// Retry on the original frame when the first reading misses required fields.
export async function readNationalId(worker, primary, original, options = {}) {
    const { side, outlineFound, type = 'PhilSys ID', firstReading, allowSpatial = false, isCurrent = () => true } = options;
    const isBack = side === 'back';
    let firstOptions = {};
    if (side === 'front' && type === "Voter's ID" && outlineFound) {
        // Focus on the text area in the supplied layout; the retry uses the entire image.
        firstOptions = { rectangle: { left: Math.floor(primary.width * .34), top: Math.floor(primary.height * .28), width: Math.floor(primary.width * .43), height: Math.floor(primary.height * .45) } };
    }
    const ratio = primary.width / primary.height;
    const framedDigital = type === 'ePhilID' && !outlineFound && ratio >= 1.45 && ratio <= 1.85;
    const useRegions = ['PhilSys ID', 'ePhilID'].includes(type) && side === 'front' && (outlineFound || framedDigital) && allowSpatial;
    // Sparse text mode finds isolated printed labels anywhere on the back.
    await worker.setParameters({ tessedit_pageseg_mode: isBack ? '11' : '3' });
    // The supported back scan supplies only sex. Other back-side text belongs outside the form.
    const parseFields = text => {
        const values = parseNationalId(text, type);
        if (!isBack) return values;
        return values.sex ? { sex: values.sex } : {};
    };
    const output = useRegions ? { tsv: true, text: true } : undefined;
    const reading = firstReading && !firstOptions.rectangle ? firstReading : await worker.recognize(primary, firstOptions, output);
    const textValues = parseFields(reading.data.text);
    let positional = useRegions ? readPhilSysRegions(reading.data.tsv, primary.width, primary.height) : {};
    // For an already cropped digital image, require a label-based reading to
    // agree with its position before trusting this optional layout fallback.
    if (framedDigital && !Object.keys(positional).some(name => textValues[name] && textValues[name].trim().toLocaleUpperCase() === positional[name].trim().toLocaleUpperCase())) positional = {};
    const initial = mergeIdReadings(textValues, positional);
    const first = initial.values;
    const required = isBack ? ['sex'] : ['first_name', 'last_name', 'birth_date'];
    if (side === 'front' && type === "Driver's license") required.push('sex');
    if (!isCurrent() || required.every(name => first[name])) return initial;
    try {
        await worker.setParameters({ tessedit_pageseg_mode: isBack ? '3' : '11' });
        if (!isCurrent()) return { values: {}, conflicts: [] };
        const secondImage = original || primary;
        const useRetryRegions = useRegions && secondImage === primary;
        const retryReading = await worker.recognize(secondImage, {}, useRetryRegions ? { text: true, tsv: true } : undefined);
        const second = parseFields(retryReading.data.text);
        let retryPositions = useRetryRegions ? readPhilSysRegions(retryReading.data.tsv, primary.width, primary.height) : {};
        if (framedDigital && !Object.keys(retryPositions).some(name => {
            const anchor = second[name] || textValues[name];
            return anchor && anchor.trim().toLocaleUpperCase() === retryPositions[name].trim().toLocaleUpperCase();
        })) retryPositions = {};
        if (!isCurrent()) return { values: {}, conflicts: [] };
        const retry = mergeIdReadings(second, retryPositions);
        const combined = mergeIdReadings(first, retry.values);
        const conflicts = [...new Set([...initial.conflicts, ...retry.conflicts, ...combined.conflicts])];
        for (const name of conflicts) delete combined.values[name];
        return { values: combined.values, conflicts };
    } catch (_) {
        // A failed optional retry must not discard a successful first reading.
        return initial;
    }
}
