import { parseNationalId } from './id-parser.js';

function readRegionValue(name, words) {
    const value = words.sort((a, b) => a.left - b.left).map(word => word.text).join(' ').trim();
    if (name === 'birth_date') return parseNationalId(`Date of Birth\n${value}`).birth_date;
    if (value === value.toLocaleUpperCase() && /^[\p{L} .,'’\-]{2,100}$/u.test(value)) return value;
    return null;
}

const regions = {
    last_name: [.36, .455], first_name: [.465, .565],
    middle_name: [.61, .70], birth_date: [.71, .82],
};

function readWord(line, width, height) {
    const columns = line.split('\t');
    if (columns.length < 12 || columns[0] !== '5') return null;
    const [left, top, wordWidth, wordHeight, confidence] = columns.slice(6, 11).map(Number);
    const text = columns.slice(11).join('\t').trim();
    if (!text || ![left, top, wordWidth, wordHeight, confidence].every(Number.isFinite)) return null;
    const x = (left + wordWidth / 2) / width;
    if (x < .40 || x > .94) return null;
    const y = (top + wordHeight / 2) / height;
    return { left, text, y, confidence, key: columns.slice(1, 5).join(':') };
}

function groupWord(groups, { left, text, y, confidence, key }) {
    for (const [name, [start, end]] of Object.entries(regions)) {
        if (y < start || y > end) continue;
        const minimum = name === 'birth_date' ? 70 : 85;
        if (confidence < minimum) continue;
        const words = groups[name].get(key) || [];
        words.push({ left, text });
        groups[name].set(key, words);
    }
}

// Use only on an identified and aligned card-shaped PhilSys front. Some ID
// versions have different layouts; ambiguous results remain empty for review.
export function readPhilSysRegions(tsv, width, height) {
    if (!tsv) return {};
    if (!width || !height) return {};
    const groups = Object.fromEntries(Object.keys(regions).map(name => [name, new Map()]));
    for (const line of tsv.split(/\r?\n/).slice(1)) {
        const word = readWord(line, width, height);
        if (word) groupWord(groups, word);
    }
    return regionResults(groups);
}

function regionResults(groups) {
    const result = {};
    for (const [name, lines] of Object.entries(groups)) {
        const values = [...lines.values()].map(words => readRegionValue(name, words)).filter(Boolean);
        if (new Set(values).size === 1) result[name] = values[0];
    }
    return result;
}
