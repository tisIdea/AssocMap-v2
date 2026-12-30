import { financeDrawer } from './project-finance';

const unavailable = 'Unavailable';
const dateFormat = new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeZone: 'UTC' });
const submittedFormat = new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Manila' });

function element(tag, text, className) {
    const node = document.createElement(tag);
    if (text) node.textContent = text;
    if (className) node.className = className;
    return node;
}

function date(value) {
    return value ? dateFormat.format(new Date(value)) : unavailable;
}

function label(value) {
    return value ? value.charAt(0).toUpperCase() + value.slice(1) : unavailable;
}

function kg(value) {
    if (value == null) return unavailable;
    const [whole, fraction = ''] = String(value).split('.');
    const digits = fraction.replace(/0+$/, '');
    return `${whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',')}${digits ? '.' + digits : ''} kg`;
}

function facts(container, entries) {
    container.replaceChildren(...entries.map(([key, value]) => {
        const item = element('div');
        item.append(element('dt', key), element('dd', value));
        return item;
    }));
}

function loadError(error) {
    return error instanceof TypeError || error.name === 'TimeoutError'
        ? 'The request could not finish. Check your connection and retry.' : error.message;
}

function renderPerformance(panel, config, result) {
    const metrics = panel.querySelector('[data-harvest-metrics]');
    const performance = config.showPerformance;
    const totalLoss = result.performance === 'Total Production Loss';
    const expectedKg = result.status === 'growing' ? config.currentForecastKg : result.baseline_kg;
    const expectedYield = ['Expected yield', expectedKg == null ? 'No Estimate' : kg(expectedKg)];
    facts(metrics, performance ? [
        expectedYield,
        ['Actual cumulative yield', kg(result.total_kg)],
        ['Variance', result.variance_kg == null ? 'Unavailable' : kg(result.variance_kg)],
        ['Achievement', result.achievement_percent == null ? 'Unavailable' : `${result.achievement_percent}%`],
    ] : [
        ['Total harvested', kg(result.total_kg)],
        expectedYield,
        ['Partial harvests', String(result.partial_count)],
        ['Cycle status', label(result.status)],
    ]);
    metrics.hidden = false;
    if (!performance) return;

    const comparison = panel.querySelector('[data-harvest-comparison]');
    facts(comparison.querySelector('[data-harvest-performance]'), [
        ['Expected harvest date', result.expected_harvest_on ? date(result.expected_harvest_on) : 'No Schedule'],
        ['Actual final harvest date', result.final_harvest_date ? date(result.final_harvest_date) : (result.loss_closed_on ? 'Closed by loss on ' + date(result.loss_closed_on) : 'Awaiting final harvest')],
        ['Yield comparison', result.performance ?? (result.final_harvest_date || result.loss_closed_on ? 'No Estimate' : 'Available after final harvest')],
        ...(!totalLoss && !result.loss_closed_on ? [['Timing', result.timing ?? (result.expected_harvest_on ? 'Available after final harvest' : 'No Schedule')]] : []),
    ]);
    comparison.hidden = false;
}

function setupDetail(panel, config, get) {
    const dialog = panel.querySelector('[data-harvest-detail]');
    const correction = panel.querySelector('[data-production-open="harvest-correct"]');
    const form = panel.parentElement.querySelector('[data-production-editor="harvest-correct"] form');
    const correctionPath = form?.dataset.path;
    const state = dialog.querySelector('[data-harvest-detail-status]');
    const retry = dialog.querySelector('[data-harvest-detail-retry]');
    const details = dialog.querySelector('[data-harvest-detail-facts]');
    const audit = dialog.querySelector('[data-harvest-audit]');
    const block = dialog.querySelector('[data-harvest-correction-block]');
    const finance = financeDrawer(panel.querySelector('[data-harvest-finance-workspace]'));
    const financeSection = dialog.querySelector('[data-harvest-finance]');
    const financeLink = dialog.querySelector('[data-harvest-finance-link]');
    const allocations = [...dialog.querySelectorAll('[data-allocation]')];
    let selected;
    let opener;
    let context = config;
    let loaded;
    let allocating = false;

    function remember(id) {
        const url = new URL(location.href);
        if (id) url.searchParams.set('selected_harvest', id);
        else url.searchParams.delete('selected_harvest');
        history.replaceState(history.state, '', url);
    }

    async function load() {
        state.textContent = 'Loading harvest details…';
        retry.hidden = true;
        details.replaceChildren();
        if (audit) audit.hidden = true;
        if (block) block.hidden = true;
        if (correction) correction.hidden = true;
        if (financeSection) financeSection.hidden = true;
        allocations.forEach(button => { button.hidden = true; });
        loaded = null;
        const id = selected;
        try {
            const record = await get(config.detail.replace('CYCLE_ID', context.cycleId).replace('HARVEST_ID', id));
            if (id !== selected) return;
            facts(details, [
                ['Production unit', context.unit], ['Cycle', String(context.cycle)],
                ['Record reference', record.id], ['Harvest type', label(record.kind)],
                ['Actual harvest date', date(record.harvest_date)], ['Quantity', kg(record.quantity)],
                ['Weight basis', record.weight_basis ? label(record.weight_basis) : 'Not applicable'],
                ['Recorded status', record.voided_at ? 'Voided' : 'Recorded'],
                ['Submitted', record.submitted_at ? submittedFormat.format(new Date(record.submitted_at)) : unavailable],
                ['Linked production loss', record.loss_issue_id ?? 'None'], ['Remarks', record.remarks ?? 'None'],
            ]);
            state.textContent = '';
            if (record.finance && financeSection) {
                loaded = record;
                financeSection.hidden = false;
                financeSection.querySelector('[data-harvest-available]').textContent = kg(record.finance.available_kg);
                const url = new URL(config.financeUrl, location.origin);
                url.searchParams.set('selected_harvest', record.id);
                if (new URL(location.href).searchParams.get('cycle')) {
                    url.searchParams.set('finance_cycle', context.cycleId);
                }
                financeLink.href = url;
                allocations.forEach(button => { button.hidden = !record.finance.can_record; });
            }
            if (!audit) return;
            audit.hidden = false;
            facts(audit.querySelector('[data-harvest-audit-facts]'), [
                ['Actual recorder', record.recorder_name ?? unavailable],
                ['Covered officer role', record.covered_role ? label(record.covered_role) : 'Direct recording'],
                ['Fallback reason', record.fallback_reason ?? 'None'],
                ...(record.voided_at ? [['Voided by', record.voided_by_name ?? unavailable], ['Void reason', record.void_reason ?? unavailable]] : []),
            ]);
            if (record.correction_block) {
                block.textContent = `Correction unavailable. ${record.correction_block}`;
                block.hidden = false;
            } else if (correction) {
                form.dataset.path = correctionPath.replace('CYCLE_ID', context.cycleId).replace('HARVEST_ID', record.id);
                form.elements.harvest_date.min = context.started;
                form.elements.harvest_date.value = record.harvest_date;
                form.elements.quantity.value = record.quantity;
                form.elements.reason.value = '';
                form.querySelector('[data-harvest-original]').textContent = `${label(record.kind)} · ${date(record.harvest_date)} · ${kg(record.quantity)}`;
                correction.hidden = false;
            }
        } catch (error) {
            if (id !== selected) return;
            state.textContent = loadError(error);
            retry.hidden = false;
        }
    }

    retry.addEventListener('click', load);
    dialog.addEventListener('close', () => {
        if (allocating) return;
        selected = null;
        remember(null);
        opener?.focus();
    });
    const open = (id, trigger) => {
        selected = id;
        opener = trigger;
        context = trigger.dataset.projectHarvest ? {
            cycleId: trigger.dataset.cycle, cycle: trigger.dataset.cycleNumber,
            unit: trigger.dataset.unit, started: trigger.dataset.started,
        } : config;
        remember(id);
        dialog.showModal();
        dialog.querySelector('h2').focus();
        load();
    };
    allocations.forEach(button => button.addEventListener('click', () => {
        if (!loaded || !finance) return;
        const record = loaded;
        const trigger = opener;
        allocating = true;
        dialog.close();
        finance.allocation(button.dataset.allocation, {
            id: record.id,
            cycle: context.cycleId,
            date: record.harvest_date,
            dateLabel: date(record.harvest_date),
            available: record.finance.available_kg,
            availableLabel: kg(record.finance.available_kg),
            context: [context.unit, 'Cycle ' + context.cycle, label(record.kind) + ' harvest'].filter(Boolean).join(' · '),
        }, () => {
            allocating = false;
            open(record.id, trigger);
        });
    }));
    return open;
}

function renderTable(table, records, open) {
    table.querySelector('tbody').replaceChildren(...records.map(record => {
        const row = element('tr');
        const heading = element('th', date(record.harvest_date));
        heading.scope = 'row';
        row.append(heading);
        for (const [name, value] of [
            ['Harvest type', label(record.kind)], ['Quantity', kg(record.quantity)],
            ['Weight basis', record.weight_basis ? label(record.weight_basis) : 'Not applicable'],
            ['Record status', record.voided_at ? 'Voided' : 'Recorded'],
        ]) {
            const cell = element('td');
            const badge = name === 'Record status' || name === 'Harvest type';
            const content = element(badge ? 'span' : 'strong', value, badge ? 'inventory-badge' : '');
            if (badge) content.dataset.status = value.toLowerCase();
            cell.append(element('span', name, 'inventory-mobile-label'), content);
            row.append(cell);
        }
        const action = element('td');
        const actions = element('div', '', 'inventory-actions');
        const button = element('button', 'View Details', 'workspace-button workspace-button-secondary');
        button.type = 'button';
        button.dataset.harvestRecord = record.id;
        button.setAttribute('aria-label', `View Details for ${label(record.kind)} harvest on ${date(record.harvest_date)}, ${kg(record.quantity)}`);
        button.addEventListener('click', () => open(record.id, button));
        actions.append(button);
        action.append(actions);
        row.append(action);
        return row;
    }));
}

function setupHistory(panel, config, get) {
    const open = setupDetail(panel, config, get);
    const retry = panel.querySelector('[data-harvest-history-retry]');
    const status = panel.querySelector('[data-harvest-history-status]');
    const table = panel.querySelector('[data-harvest-table]');
    const pages = panel.querySelector('[data-harvest-pages]');
    const previous = panel.querySelector('[data-harvest-previous]');
    const next = panel.querySelector('[data-harvest-next]');
    const address = new URL(location.href);
    const selected = address.searchParams.get('selected_harvest');
    let restore = true;
    let page = pages ? Math.max(1, Number.parseInt(address.searchParams.get('harvest_page'), 10) || 1) : 1;
    let loading = false;

    async function load() {
        if (loading) return;
        loading = true;
        status.hidden = false;
        status.textContent = 'Loading harvest records…';
        retry.hidden = true;
        if (previous) previous.disabled = true;
        if (next) next.disabled = true;
        try {
            const result = await get(`${config.history}?page=${page}`);
            const records = pages ? result.data : result.data.filter(record => !record.voided_at).slice(0, 4);
            renderTable(table, records, open);
            table.hidden = !records.length;
            status.hidden = Boolean(records.length);
            status.textContent = 'No harvest records to display.';
            if (restore && selected) {
                const button = table.querySelector(`[data-harvest-record="${CSS.escape(selected)}"]`);
                if (button) open(selected, button);
            }
            restore = false;
            if (!pages) return;
            pages.hidden = page === 1 && !result.next_page_url;
            previous.disabled = page <= 1;
            next.disabled = !result.next_page_url;
            panel.querySelector('[data-harvest-page]').textContent = `Page ${page}`;
            const current = new URL(location.href);
            if (page > 1) current.searchParams.set('harvest_page', page);
            else current.searchParams.delete('harvest_page');
            history.replaceState(history.state, '', current);
        } catch (error) {
            table.hidden = true;
            status.textContent = loadError(error);
            retry.hidden = false;
        } finally {
            loading = false;
        }
    }

    previous?.addEventListener('click', () => { page--; load(); });
    next?.addEventListener('click', () => { page++; load(); });
    retry.addEventListener('click', load);
    load();
}

export function initializeHarvest(root, config, get) {
    if (!config) return;
    const panel = root.querySelector('[data-harvest-workspace]');
    if (config.mode === 'project') {
        const open = setupDetail(panel, config, get);
        panel.querySelectorAll('[data-project-harvest]').forEach(button => {
            button.disabled = false;
            button.addEventListener('click', () => open(button.dataset.projectHarvest, button));
        });
        const selected = new URL(location.href).searchParams.get('selected_harvest');
        if (selected) {
            const button = panel.querySelector(`[data-project-harvest="${CSS.escape(selected)}"]`);
            if (button) open(selected, button);
        }
        return;
    }
    const state = panel.querySelector('[data-harvest-status]');
    const retry = panel.querySelector('[data-harvest-retry]');

    async function load() {
        state.hidden = false;
        state.textContent = 'Loading harvest totals…';
        retry.hidden = true;
        try {
            renderPerformance(panel, config, await get(config.performance));
            state.hidden = true;
        } catch (error) {
            state.textContent = loadError(error);
            retry.hidden = false;
        }
    }

    retry.addEventListener('click', load);
    load();
    if (config.history) setupHistory(panel, config, get);
}

export function harvestEditor(editor, config, get) {
    const mode = editor.dataset.productionEditor;
    const form = editor.querySelector('form');
    const fields = editor.querySelector('[data-production-fields]');
    const panel = editor.querySelector('[data-harvest-review]');
    const back = editor.querySelector('[data-review-back]');
    const submit = editor.querySelector('[data-production-submit]');
    const initial = submit.textContent;
    let performance;
    const regular = mode === 'harvest';
    const report = mode === 'loss';

    function updateForm() {
        if (!regular) return;
        const final = form.elements.kind.value === 'final';
        form.elements.harvest_date.min = [config.started, final ? performance?.latest_partial_on : ''].filter(Boolean).sort().at(-1);
        if (regular) editor.querySelector('[data-final-notice]').hidden = !final;
        submit.dataset.readyLabel = regular && final ? 'Review Final Harvest' : initial;
        submit.textContent = submit.dataset.readyLabel;
    }

    function edit() {
        panel.hidden = true;
        fields.hidden = false;
        back.hidden = true;
        submit.dataset.readyLabel = initial;
        submit.textContent = initial;
        updateForm();
    }

    form.elements.kind?.addEventListener('change', updateForm);
    back.addEventListener('click', () => {
        edit();
        fields.querySelector('input:not([type="hidden"]), select')?.focus();
    });

    return {
        async load() {
            performance = await get(config.performance);
            if (performance.status !== 'growing') throw new Error('This cycle has closed. Refresh the cycle before recording another harvest.');
            const basis = form.elements.weight_basis;
            if (basis && performance.weight_basis) {
                basis.value = performance.weight_basis;
                for (const option of basis.options) option.disabled = option.value !== basis.value;
            }
            updateForm();
        },
        edit,
        review() {
            if (!panel.hidden || (regular && form.elements.kind.value === 'partial')) return false;
            const title = editor.querySelector('[data-review-title]');
            let entries;
            let notice;
            if (mode.startsWith('loss-')) {
                title.textContent = editor.querySelector('h2').textContent;
                entries = [['Reason or findings', form.elements.reason.value]];
                if (form.elements.incident_on) entries.push(['Incident date', date(form.elements.incident_on.value)]);
                if (form.elements.title) entries.push(['Incident', form.elements.title.value], ['Description', form.elements.description.value]);
                const reviewed = form.elements.reviewed_kg;
                if (reviewed) entries.push(['Harvested yield', kg(reviewed.value)]);
                notice = reviewed
                    ? 'Confirming the loss of all remaining stock closes only this cycle. Actual harvests are preserved.'
                    : 'The report history is retained and the cycle stays Growing.';
            } else if (report) {
                title.textContent = 'Confirm Production Loss Report';
                entries = [['Incident', form.elements.title.value], ['Incident date', date(form.elements.incident_on.value)]];
                notice = 'The report documents this incident and leaves the production cycle Growing.';
            } else if (mode === 'harvest-correct') {
                title.textContent = 'Confirm Harvest Correction';
                entries = [
                    ['Original record', editor.querySelector('[data-harvest-original]').textContent],
                    ['Corrected date', date(form.elements.harvest_date.value)],
                    ['Corrected quantity', kg(form.elements.quantity.value)],
                    ['Reason', form.elements.reason.value],
                ];
                notice = 'The correction keeps the original author and updates effective yield and performance.';
            } else {
                title.textContent = 'Confirm Final Harvest';
                entries = [
                    ['Actual final date', date(form.elements.harvest_date.value)],
                    ['Previously harvested', kg(performance?.total_kg)],
                    ['Final quantity', kg(form.elements.quantity.value)],
                ];
                notice = 'This closes the selected cycle and ends any pending loss review. The project and other cycles keep their status.';
            }
            facts(editor.querySelector('[data-review-facts]'), entries);
            editor.querySelector('[data-review-notice]').textContent = notice;
            fields.hidden = true;
            panel.hidden = false;
            back.hidden = false;
            submit.dataset.readyLabel = title.textContent;
            submit.textContent = submit.dataset.readyLabel;
            title.focus();
            return true;
        },
    };
}
