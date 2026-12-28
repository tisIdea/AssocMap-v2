// Enhance detail links while preserving the server-rendered page as a fallback.
const dialog = document.querySelector('.audit-dialog');
if (dialog && typeof dialog.showModal === 'function') {
    const content = dialog.querySelector('[data-audit-content]');
    let opener;
    let pending;
    dialog.querySelector('[data-audit-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => { pending?.abort(); opener?.focus(); });
    document.querySelectorAll('[data-audit-detail]').forEach((link) => {
        link.addEventListener('click', async (event) => {
            if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            opener = link;
            pending = new AbortController();
            content.textContent = 'Loading audit details…';
            dialog.showModal();
            try {
                const response = await fetch(link.href, { headers: { Accept: 'application/json' }, signal: pending.signal });
                if (!response.ok) throw new Error('Request failed');
                const entry = await response.json();
                content.replaceChildren();
                const list = document.createElement('dl');
                const add = (label, value) => {
                    const term = document.createElement('dt');
                    const detail = document.createElement('dd');
                    term.textContent = label;
                    detail.textContent = value == null || value === '' ? 'Not recorded' : String(value);
                    list.append(term, detail);
                };
                add('Event', entry.event);
                add('Outcome', entry.outcome);
                // SQLite timestamps lack an offset; audit timestamps are stored as UTC.
                const timestamp = entry.occurred_at.replace(' ', 'T');
                const utc = /(?:Z|[+-]\d\d(?::?\d\d)?)$/i.test(timestamp) ? timestamp : timestamp + 'Z';
                add('When', new Date(utc).toLocaleString('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium', timeStyle: 'medium' }));
                add('Actor', entry.actor_name);
                add('Role', entry.actor_role);
                add('Record', [entry.subject_type, entry.subject_id].filter(Boolean).join(' '));
                const parse = (value) => { try { return typeof value === 'string' ? JSON.parse(value) : value || {}; } catch { return {}; } };
                const before = parse(entry.old_values);
                const after = parse(entry.new_values);
                add('Request ID', entry.request_id);
                add('IP address', entry.ip_address);
                content.append(list);
                const heading = document.createElement('h3');
                heading.textContent = 'Changes';
                content.append(heading);
                const fields = new Set([...Object.keys(before), ...Object.keys(after)]);
                if (!fields.size) {
                    const empty = document.createElement('p');
                    empty.textContent = 'No field changes recorded.';
                    content.append(empty);
                } else {
                    // Use textContent for every cell because stored audit values are untrusted.
                    const table = document.createElement('table');
                    const head = table.createTHead().insertRow();
                    ['Field', 'Before', 'After'].forEach((label) => {
                        const cell = document.createElement('th');
                        cell.scope = 'col';
                        cell.textContent = label;
                        head.append(cell);
                    });
                    const body = table.createTBody();
                    const display = (value) => value == null ? 'Not recorded' : typeof value === 'boolean' ? (value ? 'Yes' : 'No') : typeof value === 'object' ? 'Not available' : String(value);
                    fields.forEach((field) => {
                        const row = body.insertRow();
                        [field.replaceAll('_', ' '), display(before[field]), display(after[field])].forEach((value) => {
                            row.insertCell().textContent = value;
                        });
                    });
                    content.append(table);
                }
            } catch (error) {
                if (error.name !== 'AbortError') content.textContent = navigator.onLine ? 'Could not load audit details. Close and try again.' : 'You are offline. Reconnect and try again.';
            }
        });
    });
}
