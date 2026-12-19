import { initAssociationEstablishment } from './association-establishment';

const form = document.querySelector('[data-roster-selection]');

if (form) {
    const preview = form.querySelector('[data-roster-preview]');
    if (preview) initRosterPreview(preview);

    form.addEventListener('submit', () => {
        const selectedRows = (selector) => Array.from(
            form.querySelectorAll(selector),
            (input) => Number(input.value),
        );
        const president = form.querySelector('[data-president-row]')?.value;

        form.elements.namedItem('selection').value = JSON.stringify({
            approved_rows: selectedRows('[data-approve-row]:checked'),
            reviewed_rows: selectedRows('[data-review-row]:checked'),
            president_row: president ? Number(president) : null,
        });
    });
}

function initRosterPreview(preview) {
    const pageSize = 5;
    const filters = [...preview.querySelectorAll('[data-roster-filter]')];
    const rows = [...preview.querySelectorAll('[data-roster-row]')].map((element) => ({
        element,
        status: element.dataset.rosterRow,
        approval: element.querySelector('[data-approve-row]'),
        review: element.querySelector('[data-review-row]'),
        details: element.querySelector('[data-roster-details]'),
    }));
    const selectAll = preview.querySelector('[data-roster-select-all]');
    const rowCount = preview.querySelector('[data-roster-count]');
    const more = preview.querySelector('[data-roster-more]');
    const empty = preview.querySelector('[data-roster-empty]');
    const next = preview.querySelector('[data-roster-advance]');
    const hint = preview.querySelector('[data-roster-selection-hint]');
    let activeFilter = 'all';
    let visibleLimit = pageSize;

    const matchingRows = () => rows.filter((row) => activeFilter === 'all' || row.status === activeFilter);
    const matchingApprovals = () => matchingRows().map((row) => row.approval).filter(Boolean);

    function updateSelection() {
        const approvals = matchingApprovals();
        const checked = approvals.filter((input) => input.checked).length;
        selectAll.checked = checked > 0 && checked === approvals.length;
        selectAll.indeterminate = checked > 0 && checked < approvals.length;
        selectAll.disabled = approvals.length === 0;

        const selected = rows.filter((row) => row.approval?.checked);
        const needsReview = selected.some((row) => row.review && !row.review.checked);
        next.disabled = selected.length < 15 || needsReview;
        const message = needsReview ? 'Confirm or deselect the members flagged for review.' : '';
        hint.textContent = message || (selected.length < 15 ? `Select at least 15 members to continue. ${selected.length} selected.` : '');
        hint.hidden = !hint.textContent;
        if (next.hasAttribute('data-roster-import')) {
            next.textContent = `Import ${selected.length} ${selected.length === 1 ? 'Member' : 'Members'}`;
        }
    }

    function updateView() {
        const matches = matchingRows();
        const shown = matches.slice(0, visibleLimit);
        const visibleRows = new Set(shown);
        rows.forEach((row) => { row.element.hidden = !visibleRows.has(row); });
        rowCount.textContent = `Showing ${shown.length} of ${matches.length} ${activeFilter === 'all' ? 'parsed' : 'matching'} rows`;
        more.hidden = shown.length >= matches.length;
        empty.hidden = matches.length > 0;
        filters.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.rosterFilter === activeFilter)));
        updateSelection();
    }

    function setDetails(button, expanded) {
        const details = document.getElementById(button.getAttribute('aria-controls'));
        details.hidden = !expanded;
        button.setAttribute('aria-expanded', String(expanded));
        button.querySelector('[data-roster-details-label]').textContent = expanded ? 'Hide CSV' : 'CSV details';
    }

    rows.forEach(({ details }) => { details.hidden = false; });
    if (rows[0]) setDetails(rows[0].details, true);
    preview.querySelector('[data-roster-filters]').hidden = false;
    preview.querySelector('[data-roster-bulk]').hidden = false;
    preview.addEventListener('change', (event) => {
        if (event.target === selectAll) {
            matchingApprovals().forEach((input) => { input.checked = selectAll.checked; });
        }
        updateSelection();
    });

    preview.addEventListener('click', (event) => {
        const filter = event.target.closest('[data-roster-filter]');
        if (filter) {
            activeFilter = filter.dataset.rosterFilter;
            visibleLimit = pageSize;
            updateView();
        }

        const details = event.target.closest('[data-roster-details]');
        if (details) setDetails(details, details.getAttribute('aria-expanded') !== 'true');

        if (event.target === more) {
            const firstNewRow = matchingRows()[visibleLimit];
            visibleLimit += pageSize;
            updateView();
            (firstNewRow?.approval ?? firstNewRow?.details)?.focus();
        }
    });
    updateView();
}

initAssociationEstablishment();
