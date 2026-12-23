import { parseNationalId } from './id-parser.js';
import { readPhilSysRegions } from './id-spatial.js';
import { combineReadings, mergeIdReadings } from './id-readings.js';

export { mergeIdReadings };

function firstRectangle(image, { side, type, outlineFound }) {
    if (!outlineFound) return {};
    if (side === 'back' && type === 'PhilSys ID') {
        return { rectangle: { left: 0, top: 0, width: Math.floor(image.width * .68), height: image.height } };
    }
    if (side === 'front' && type === "Voter's ID") {
        // Focus on the text area in the supplied layout; the retry uses the entire image.
        return { rectangle: { left: Math.floor(image.width * .34), top: Math.floor(image.height * .28), width: Math.floor(image.width * .43), height: Math.floor(image.height * .45) } };
    }
    return {};
}

function regionOptions(image, { side, type, outlineFound, allowSpatial }) {
    const ratio = image.width / image.height;
    const isDigitalCrop = type === 'ePhilID' && !outlineFound;
    const framedDigital = isDigitalCrop && ratio >= 1.45 && ratio <= 1.85;
    const supportedFront = side === 'front' && ['PhilSys ID', 'ePhilID'].includes(type);
    const hasKnownLayout = outlineFound || framedDigital;
    const useRegions = supportedFront && hasKnownLayout && allowSpatial;
    return { framedDigital, useRegions };
}

function readPositions(reading, image, { useRegions, framedDigital }, anchorValue) {
    if (!useRegions) return {};
    const positions = readPhilSysRegions(reading.data.tsv, image.width, image.height);
    if (!framedDigital) return positions;
    // An already cropped digital card needs independent text evidence for the layout.
    const agrees = Object.keys(positions).some(name => {
        const anchor = anchorValue(name);
        return anchor && anchor.trim().toLocaleUpperCase() === positions[name].trim().toLocaleUpperCase();
    });
    return agrees ? positions : {};
}

// Retry sparse text on the original frame only when the first reading missed key fields.
export async function readNationalId(worker, primary, original, options = {}) {
    const {
        side, outlineFound, type = 'PhilSys ID', firstReading, allowSpatial = false, isCurrent = () => true,
    } = options;
    const firstOptions = firstRectangle(primary, { side, type, outlineFound });
    const regions = regionOptions(primary, { side, type, outlineFound, allowSpatial });
    await worker.setParameters({ tessedit_pageseg_mode: side === 'back' ? '11' : '3' });
    const parseFields = text => {
        const values = parseNationalId(text, type);
        return side === 'back' ? (values.sex ? { sex: values.sex } : {}) : values;
    };
    const { initial, textValues } = await readInitial(worker, primary, {
        firstOptions, firstReading, regions, parseFields,
    });
    const required = side === 'back' ? ['sex'] : ['first_name', 'last_name', 'birth_date'];
    if (!isCurrent() || required.every(name => initial.values[name])) return initial;

    try {
        return await retryReading(worker, { primary, secondImage: original || primary }, {
            side, parseFields, regions, isCurrent, textValues, initial,
        });
    } catch {
        // A failed optional retry must not discard a successful first reading.
        return initial;
    }
}

async function readInitial(worker, primary, { firstOptions, firstReading, regions, parseFields }) {
    const output = regions.useRegions ? { tsv: true, text: true } : undefined;
    const reading = firstReading && !firstOptions.rectangle ? firstReading : await worker.recognize(primary, firstOptions, output);
    const textValues = parseFields(reading.data.text);
    const positions = readPositions(reading, primary, regions, name => textValues[name]);
    const initial = mergeIdReadings(textValues, positions);
    return { initial, textValues };
}

async function retryReading(worker, { primary, secondImage }, { side, parseFields, regions, isCurrent, textValues, initial }) {
    await worker.setParameters({ tessedit_pageseg_mode: side === 'back' ? '3' : '11' });
    if (!isCurrent()) return { values: {}, conflicts: [] };
    const useRetryRegions = regions.useRegions && secondImage === primary;
    const retryOutput = useRetryRegions ? { text: true, tsv: true } : undefined;
    const reading = await worker.recognize(secondImage, {}, retryOutput);
    const second = parseFields(reading.data.text);
    const retryPositions = readPositions(reading, primary, { ...regions, useRegions: useRetryRegions }, name => second[name] || textValues[name]);
    if (!isCurrent()) return { values: {}, conflicts: [] };
    return combineReadings(initial, mergeIdReadings(second, retryPositions));
}
