// Disagreeing OCR readings are left empty rather than guessed.
export function mergeIdReadings(first, second) {
    const values = {};
    const conflicts = [];
    const normalize = value => value.trim().replace(/\s+/g, ' ').toLocaleUpperCase();
    for (const name of new Set([...Object.keys(first), ...Object.keys(second)])) {
        const a = first[name];
        const b = second[name];
        const bothRead = a && b;
        if (bothRead && normalize(a) !== normalize(b)) conflicts.push(name);
        else if (a || b) values[name] = a || b;
    }
    return { values, conflicts };
}

export function combineReadings(initial, retry) {
    const combined = mergeIdReadings(initial.values, retry.values);
    const conflicts = [...new Set([...initial.conflicts, ...retry.conflicts, ...combined.conflicts])];
    for (const name of conflicts) delete combined.values[name];
    return { values: combined.values, conflicts };
}
