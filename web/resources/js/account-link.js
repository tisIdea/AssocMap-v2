const form = document.querySelector('[data-account-link]');

if (form) {
    const fields = form.elements;
    const find = form.querySelector('[data-find-member]');
    const status = form.querySelector('[data-roster-status]');
    let pending;

    function resetRoster() {
        pending?.abort();
        fields.membership_id.options.length = 1;
        status.textContent = '';
        find.disabled = false;
    }

    function changeSource() {
        resetRoster();
        fields.tracking_number.value = '';
        form.querySelectorAll('[data-source]').forEach(group => {
            group.hidden = group.disabled = group.dataset.source !== fields.source.value;
        });
    }

    for (const field of [fields.email, fields.association_id, fields.search]) {
        field.addEventListener('input', resetRoster);
    }
    form.querySelectorAll('[name="source"]').forEach(radio => radio.addEventListener('change', changeSource));
    fields.search.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            find.click();
        }
    });
    changeSource();

    find.addEventListener('click', async () => {
        const inputs = [fields.email, fields.association_id, fields.search];
        if (inputs.some(input => !input.reportValidity())) return;
        resetRoster();
        pending = new AbortController();
        const { signal } = pending;
        find.disabled = true;
        status.textContent = 'Searching roster…';
        try {
            const body = new FormData();
            for (const field of [fields._token, ...inputs]) body.append(field.name, field.value);
            const response = await fetch(form.dataset.rosterUrl, {
                method: 'POST', headers: { Accept: 'application/json' }, body, signal, cache: 'no-store',
            });
            if (response.status === 422) {
                status.textContent = 'Check the existing account email, association and member name.';
                return;
            }
            if (!response.ok) throw new Error();
            const matches = await response.json();
            if (signal.aborted) return;
            for (const member of matches) fields.membership_id.add(new Option(member.name, member.id));
            status.textContent = matches.length ? 'Select the matching member below.' : 'No eligible member found. Check the account and roster details.';
        } catch {
            if (!signal.aborted) status.textContent = 'Roster search unavailable. Refresh the page and try again.';
        } finally {
            if (!signal.aborted) find.disabled = false;
        }
    });
    form.addEventListener('submit', () => { form.querySelector('[type="submit"]').disabled = true; });
    window.addEventListener('pageshow', () => {
        changeSource();
        form.querySelector('[type="submit"]').disabled = false;
    });
}
