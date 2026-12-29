const toggle = document.querySelector('.audit-toggle');
if (toggle) {
    toggle.hidden = false;
    toggle.addEventListener('click', () => {
        toggle.setAttribute('aria-expanded', String(toggle.getAttribute('aria-expanded') !== 'true'));
    });
}

// The same escaped Blade article is available as a standalone page without JavaScript.
const dialog = document.querySelector('.audit-dialog');
if (dialog && typeof dialog.showModal === 'function') {
    const content = dialog.querySelector('[data-audit-content]');
    let opener;
    let pending;

    dialog.querySelector('[data-audit-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        pending?.abort();
        content.replaceChildren();
        opener?.focus();
    });

    document.querySelectorAll('[data-audit-detail]').forEach((link) => {
        link.addEventListener('click', async (event) => {
            if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            opener = link;
            pending = new AbortController();
            const { signal } = pending;
            content.textContent = 'Loading audit details…';
            dialog.showModal();

            try {
                const response = await fetch(link.href, { cache: 'no-store', redirect: 'error', signal });
                if (!response.ok) throw new Error('Request failed');
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const entry = page.querySelector('[data-audit-entry]');
                if (!entry) throw new Error('Missing audit details');
                if (!signal.aborted) content.replaceChildren(entry);
            } catch {
                if (signal.aborted) return;
                content.textContent = navigator.onLine
                    ? 'Could not load audit details. '
                    : 'You are offline. Reconnect to view this entry. ';
                const fallback = document.createElement('a');
                fallback.href = link.href;
                fallback.textContent = 'Open details page';
                content.append(fallback);
            }
        });
    });
}
