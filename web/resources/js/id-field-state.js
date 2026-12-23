// Keep applicant corrections when an OCR request finishes or an image is replaced.
export function createIdFieldState(getField, names) {
    const revisions = new Map(names.map(name => [name, 0]));
    const automatic = new Map();
    for (const name of names) {
        const field = getField(name);
        field?.addEventListener('input', () => {
            revisions.set(name, revisions.get(name) + 1);
            automatic.delete(name);
        });
    }
    function clearAutomaticValue(name) {
        const field = getField(name);
        const previousValue = automatic.get(name);
        const wasFilledAutomatically = automatic.has(name);
        const stillHasAutomaticValue = wasFilledAutomatically && field?.value === previousValue;
        if (field && stillHasAutomaticValue) field.value = '';
        automatic.delete(name);
    }
    function canApply(name, field, value, previous) {
        if (!value || !field) return false;
        if (!previous || previous.revision > 0) return false;
        if (field.value !== previous.value || revisions.get(name) !== previous.revision) return false;
        return !field.value || automatic.get(name) === field.value;
    }
    return {
        clear(fields) {
            fields.forEach(clearAutomaticValue);
        },
        snapshot(fields) {
            return Object.fromEntries(fields.map(name => [name, { value: getField(name)?.value ?? '', revision: revisions.get(name) }]));
        },
        apply(values, fields, snapshot) {
            let count = 0;
            for (const name of fields) {
                const value = values[name];
                const field = getField(name);
                const previous = snapshot[name];
                if (!canApply(name, field, value, previous)) continue;
                field.value = value;
                automatic.set(name, value);
                count++;
            }
            return count;
        },
    };
}
