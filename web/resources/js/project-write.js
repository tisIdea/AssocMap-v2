export async function prepareProjectWrite(form, fields, expected) {
    fields.delete('_token');
    fields.set('operation_key', crypto.randomUUID());

    let body = JSON.stringify(Object.fromEntries(fields));
    let contentType = 'application/json';
    if (form.enctype === 'multipart/form-data') {
        // Keep the generated boundary and bytes together for exact replay.
        const multipart = new Request(form.action, { method: 'POST', body: fields });
        contentType = multipart.headers.get('content-type');
        body = await multipart.blob();
    }

    return {
        path: form.action,
        expected,
        body,
        headers: {
            Accept: 'application/json',
            'Content-Type': contentType,
            'X-CSRF-TOKEN': form.elements._token.value,
        },
        uncertain: false,
    };
}

export function sendProjectWrite(pending, timeout = 15000) {
    return fetch(pending.path, {
        method: 'POST',
        headers: pending.headers,
        body: pending.body,
        cache: 'no-store',
        redirect: 'manual',
        signal: AbortSignal.timeout(timeout),
    });
}