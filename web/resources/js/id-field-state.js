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
    return {
        clear(fields) {
            for (const name of fields) {
                const field = getField(name);
                if (field && automatic.has(name) && field.value === automatic.get(name)) field.value = '';
                automatic.delete(name);
            }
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
                if (!value || !field || !previous || field.value !== previous.value || revisions.get(name) !== previous.revision) continue;
                if (field.value && automatic.get(name) !== field.value) continue;
                field.value = value;
                automatic.set(name, value);
                count++;
            }
            return count;
        },
    };
}
