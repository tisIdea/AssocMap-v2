// Preview the report inside AssocMap and download the generated PDF as an attachment.
const pdfDialog = document.querySelector('[data-audit-pdf-dialog]');
const exportLinks = document.querySelectorAll('[data-audit-pdf-open], [data-audit-csv-open]');
if (pdfDialog && exportLinks.length && typeof pdfDialog.showModal === 'function') {
    const form = pdfDialog.querySelector('[data-pdf-form]');
    const preview = form.querySelector('[data-pdf-preview]');
    const status = form.querySelector('[data-pdf-status]');
    const download = form.querySelector('[type="submit"]');
    let pending;
    let opener;
    let isPdf;
    let shownFilters;
    const filterFields = form.querySelector('[data-export-filters]');
    const listFields = document.querySelectorAll('.audit-filter-fields label');
    const exportUrl = () => {
        const url = new URL(opener.href);
        filterFields.querySelectorAll('[name]').forEach(input => {
            if (input.value) url.searchParams.set(input.name, input.value);
            else url.searchParams.delete(input.name);
        });
        return url;
    };

    const updateLayout = () => {
        preview.dataset.orientation = form.elements.orientation.value;
        preview.dataset.paper = form.elements.paper.value;
        preview.dataset.margin = form.elements.margin.value;
        preview.dataset.pageNumbers = String(form.elements.page_numbers.checked);
    };

    async function requestReport(url, signal) {
        const response = await fetch(url, { signal, cache: 'no-store', headers: { Accept: 'application/json' } });
        if (!response.ok || response.redirected) {
            const error = response.status === 422 ? await response.json() : null;
            throw new Error(Object.values(error?.errors ?? {})[0]?.[0] ?? 'The report could not be prepared. Please try again.');
        }
        return response;
    }

    exportLinks.forEach(link => link.addEventListener('click', async event => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        opener = link;
        isPdf = link.hasAttribute('data-audit-pdf-open');
        const format = isPdf ? 'PDF' : 'CSV';
        pdfDialog.dataset.format = format.toLowerCase();
        pdfDialog.querySelector('h2').textContent = `Export audit log as ${format}`;
        pdfDialog.querySelector('[data-pdf-description]').textContent = isPdf
            ? 'Choose the page layout for the currently filtered activity.'
            : 'Review the columns and entries included in the filtered CSV.';
        pdfDialog.querySelector('[data-pdf-preview-label]').textContent = isPdf ? 'Layout preview' : 'CSV preview';
        pdfDialog.querySelector('[data-pdf-close]').setAttribute('aria-label', `Close ${format} export`);
        form.querySelector('[data-pdf-settings]').hidden = !isPdf;
        download.textContent = `Download ${format}`;
        filterFields.replaceChildren(filterFields.querySelector('legend'), ...[...listFields].map(label => label.cloneNode(true)));
        // Initialize from the applied URL even if the list filter form has unsaved edits.
        const applied = new URL(link.href).searchParams;
        filterFields.querySelectorAll('[name]').forEach(input => {
            input.value = applied.get(input.name) ?? '';
        });
        updateLayout();
        pdfDialog.showModal();
        refreshPreview();
    }));

    async function refreshPreview() {
        pending?.abort();
        pending = new AbortController();
        const { signal } = pending;
        shownFilters = null;
        download.disabled = true;
        preview.replaceChildren();
        status.textContent = 'Loading report preview…';
        const scopeUrl = exportUrl();
        try {
            const previewUrl = new URL(scopeUrl);
            if (!isPdf) previewUrl.searchParams.set('preview', '1');
            const response = await requestReport(previewUrl, signal);
            const report = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('.audit-print-sheet');
            if (!report) throw new Error('The report preview is unavailable.');
            if (isPdf) {
                const pageNumber = document.createElement('p');
                pageNumber.className = 'audit-pdf-page-number';
                pageNumber.textContent = 'Page 1';
                report.append(pageNumber);
            }
            if (signal.aborted) return;
            preview.replaceChildren(report);
            shownFilters = scopeUrl.href;
            status.textContent = Number(report.dataset.auditTotal) > 8 ? 'Preview shows the first 8 entries. The download includes all matching entries.' : '';
            download.disabled = false;
        } catch (error) {
            if (!signal.aborted) status.textContent = error.message;
        }
    }

    filterFields.addEventListener('change', refreshPreview);
    form.querySelector('[data-pdf-settings]').addEventListener('change', updateLayout);
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const url = exportUrl();
        if (url.href !== shownFilters) {
            refreshPreview();
            return;
        }
        const { signal } = pending;
        const mediaType = isPdf ? 'application/pdf' : 'text/csv';
        const format = isPdf ? 'PDF' : 'CSV';
        if (isPdf) {
            const settings = new FormData(form);
            settings.set('page_numbers', form.elements.page_numbers.checked ? '1' : '0');
            settings.set('download', '1');
            settings.forEach((value, key) => url.searchParams.set(key, value));
        }
        download.disabled = true;
        status.textContent = `Preparing ${format}…`;
        try {
            const response = await requestReport(url, signal);
            if (!response.headers.get('Content-Type')?.startsWith(mediaType)) throw new Error(`The ${format} is unavailable.`);
            const blob = await response.blob();
            if (signal.aborted) return;
            const file = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = file;
            link.download = response.headers.get('Content-Disposition')?.match(/filename="([^"]+)"/)?.[1] ?? `assocmap-audit-log.${format.toLowerCase()}`;
            link.click();
            setTimeout(() => URL.revokeObjectURL(file), 1000);
            status.textContent = `${format} download requested.`;
        } catch (error) {
            if (!signal.aborted) status.textContent = error.message;
        } finally {
            if (!signal.aborted) download.disabled = false;
        }
    });
    pdfDialog.querySelector('[data-pdf-close]').addEventListener('click', () => pdfDialog.close());
    pdfDialog.addEventListener('close', () => {
        pending?.abort();
        preview.replaceChildren();
        opener?.focus();
    });
}

// Follow the list's filtered cursor links without moving the page underneath the dialog.
const dialog = document.querySelector('.audit-dialog');
if (dialog && typeof dialog.showModal === 'function') {
    const content = dialog.querySelector('[data-audit-content]');
    const buttons = dialog.querySelectorAll('[data-step]');
    let opener, pending, page, index;
    const readPage = root => ({
        links: [...root.querySelectorAll('[data-audit-detail]')].map(link => link.href),
        '-1': root.querySelector('a[rel="prev"]')?.href,
        '1': root.querySelector('a[rel="next"]')?.href,
    });
    const original = readPage(document);

    async function load(url, signal) {
        const response = await fetch(url, { signal, cache: 'no-store', redirect: 'error' });
        if (!response.ok) throw new Error('Request failed');
        return new DOMParser().parseFromString(await response.text(), 'text/html');
    }

    async function navigate(step) {
        pending?.abort();
        pending = new AbortController();
        const { signal } = pending;
        content.textContent = 'Loading audit details…';
        dialog.scrollTop = 0;
        buttons.forEach(button => button.setAttribute('aria-disabled', 'true'));
        try {
            let target = page;
            let position = index + step;
            if (!page.links[position]) {
                target = readPage(await load(page[step], signal));
                position = step > 0 ? 0 : target.links.length - 1;
            }
            if (!target.links[position]) throw new Error('No entry');
            const detail = await load(target.links[position], signal);
            const entry = detail.querySelector('[data-audit-entry]');
            if (!entry || signal.aborted) throw new Error('Unavailable');
            page = target;
            index = position;
            content.replaceChildren(entry);
        } catch {
            if (!signal.aborted) content.textContent = navigator.onLine
                ? 'Could not load audit details. Please try again.' : 'You are offline. Reconnect and try again.';
        } finally {
            if (!signal.aborted) buttons.forEach(button => {
                const direction = Number(button.dataset.step);
                button.disabled = !page.links[index + direction] && !page[direction];
                button.removeAttribute('aria-disabled');
                if (button.disabled && button === document.activeElement) dialog.querySelector('[data-audit-close]').focus();
            });
        }
    }

    buttons.forEach(button => button.addEventListener('click', () => {
        if (!button.hasAttribute('aria-disabled')) navigate(Number(button.dataset.step));
    }));
    dialog.querySelector('[data-audit-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        pending?.abort();
        content.replaceChildren();
        opener?.focus();
    });
    document.querySelectorAll('[data-audit-detail]').forEach((link, position) => {
        link.addEventListener('click', event => {
            if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            opener = link;
            page = original;
            index = position;
            dialog.showModal();
            navigate(0);
        });
    });
}
