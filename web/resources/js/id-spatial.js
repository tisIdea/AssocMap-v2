import { parseNationalId } from './id-parser.js';

function readRegionValue(name, words) {
    const value = words.sort((a, b) => a.left - b.left).map(word => word.text).join(' ').trim();
    if (name === 'birth_date') return parseNationalId(`Date of Birth\n${value}`).birth_date;
    if (value === value.toLocaleUpperCase() && /^[\p{L} .,'’\-]{2,100}$/u.test(value)) return value;
    return null;
}

// Use only on an identified and aligned card-shaped PhilSys front. Some ID
// versions have different layouts; ambiguous results remain empty for review.
export function readPhilSysRegions(tsv, width, height) {
    if (!tsv || !width || !height) return {};
    const regions = {
        last_name: [.36, .455], first_name: [.465, .565],
        middle_name: [.61, .70], birth_date: [.71, .82],
    };
    const groups = Object.fromEntries(Object.keys(regions).map(name => [name, new Map()]));
    for (const line of tsv.split(/\r?\n/).slice(1)) {
        const columns = line.split('\t');
        if (columns.length < 12 || columns[0] !== '5') continue;
        const [left, top, wordWidth, wordHeight, confidence] = columns.slice(6, 11).map(Number);
        const text = columns.slice(11).join('\t').trim();
        if (![left, top, wordWidth, wordHeight, confidence].every(Number.isFinite) || !text) continue;
        const x = (left + wordWidth / 2) / width;
        const y = (top + wordHeight / 2) / height;
        if (x < .40 || x > .94) continue;
        for (const [name, [start, end]] of Object.entries(regions)) {
            if (y < start || y > end || confidence < (name === 'birth_date' ? 70 : 85)) continue;
            const key = columns.slice(1, 5).join(':');
            const words = groups[name].get(key) || [];
            words.push({ left, text });
            groups[name].set(key, words);
        }
    }
    const result = {};
    for (const [name, lines] of Object.entries(groups)) {
        const values = [];
        for (const words of lines.values()) {
            const value = readRegionValue(name, words);
            if (value) values.push(value);
        }
        if (new Set(values).size === 1) result[name] = values[0];
    }
    return result;
}
