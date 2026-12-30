import '../css/projects/inventory.css';

const root = document.querySelector('[data-project-inventory]');

if (root) initializeInventory(root);

function element(tag, text = '', className = '') {
    const node = document.createElement(tag);
    node.textContent = text;
    node.className = className;
    return node;
}

function button(label, action, primary = false) {
    const node = element('button', label, 'workspace-button' + (primary ? '' : ' workspace-button-secondary'));
    node.type = 'button';
    node.addEventListener('click', action);
    return node;
}

function label(value) {
    return value?.split('_').map(word => word.charAt(0).toUpperCase() + word.slice(1)).join(' ') ?? '—';
}

function quantity(value, unit) {
    if (value == null) return '—';
    const [whole, fraction] = String(value).split('.');
    const digits = fraction?.replace(/0+$/, '');
    return whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (digits ? '.' + digits : '') + ' ' + unit;
}

function metrics(container, items) {
    container.replaceChildren(...items.map(([name, value]) => {
        const item = element('div');
        item.append(element('dt', name), element('dd', value));
        return item;
    }));
    return container;
}

function badge(value) {
    const chip = element('span', label(value), 'inventory-badge');
    chip.dataset.status = value;
    return chip;
}

function table(headers, rows, name) {
    const grid = element('table', '', 'inventory-table');
    grid.setAttribute('aria-label', name);
    grid.setAttribute('role', 'table');
    const heading = grid.createTHead();
    heading.setAttribute('role', 'rowgroup');
    const titleRow = heading.insertRow();
    titleRow.setAttribute('role', 'row');
    headers.forEach(header => {
        const cell = element('th', header);
        cell.scope = 'col';
        cell.setAttribute('role', 'columnheader');
        titleRow.append(cell);
    });
    const body = grid.createTBody();
    body.setAttribute('role', 'rowgroup');
    rows.forEach(row => {
        const tr = body.insertRow();
        tr.setAttribute('role', 'row');
        row.forEach((content, index) => {
            const cell = index === 0 ? element('th') : element('td');
            if (index === 0) cell.scope = 'row';
            cell.setAttribute('role', index === 0 ? 'rowheader' : 'cell');
            if (index > 0 && headers[index] !== 'Actions') {
                const caption = element('span', headers[index], 'inventory-mobile-label');
                caption.setAttribute('aria-hidden', 'true');
                cell.append(caption);
            }
            cell.append(content);
            tr.append(cell);
        });
    });
    return grid;
}

const eventDate = new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeZone: 'Asia/Manila' });
const submissionDate = new Intl.DateTimeFormat('en-PH', {
    dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Manila',
});

function deliveryDate(value) {
    return eventDate.format(new Date(value + 'T00:00:00+08:00'));
}

function readError(status) {
    if (status === 401 || status === 419) return 'Your session expired. Sign in again to view these records.';
    if (status === 403 || status === 404) return 'These records are unavailable or you do not have permission to view them.';
    return 'Records could not be loaded. Check your connection and try again.';
}

function workspaceUrl(path, page) {
    const url = new URL(path, window.location.origin);
    url.searchParams.set('workspace', '1');
    url.searchParams.set('page', String(page));
    return url;
}

async function getPage(path, page) {
    const response = await fetch(workspaceUrl(path, page), {
        headers: { Accept: 'application/json' },
        cache: 'no-store',
        signal: AbortSignal.timeout(20000),
    });
    if (!response.ok) throw new Error(readError(response.status));
    return response.json();
}

const revisionLabels = {
    verify: 'Verify excess',
    correct_verify: 'Correct and verify excess',
    return_excess: 'Return excess',
    resubmit: 'Resubmit excess',
    withdraw_excess: 'Withdraw excess',
    correct_purchase: 'Correct purchase quantity',
    withdraw_purchase: 'Withdraw purchase receipt',
};

function initializeInventory(root) {
    const config = JSON.parse(root.dataset.projectInventory);
    const find = key => root.querySelector('[data-' + key + ']');
    const history = find('receipt-history');
    const editor = find('receipt-editor');
    const form = find('receipt-form');
    const edit = name => form.elements.namedItem(name);
    const search = find('input-search');
    const category = find('input-category');
    const status = find('input-status');
    const add = find('add-input');
    const pageSize = 25;
    let inputs = [];
    let shownSaad = pageSize;
    let shownAssociation = pageSize;
    let selectedHistory = null;
    let historyPage = 1;
    let historyFetch = 0;
    let action = null;
    let pending = null;
    let submitting = false;
    let returnFocus = null;
    let historyFocus = null;

    function renderInventory() {
        const saad = inputs.filter(input => input.funding_source === 'saad');
        const active = saad.filter(input => !input.voided);
        const count = value => active.filter(input => input.balance.receipt_status === value).length;
        const excess = count('excess_received');
        metrics(find('inventory-summary'), [
            ['Total Input Types', active.length],
            [excess ? 'Fully Received (incl. excess)' : 'Fully Received', count('fully_received') + excess],
            ['Partially Received', count('partially_received')],
            ['Not Received', count('not_received')],
        ]);
        const term = search.value.trim().toLowerCase();
        const filtered = saad.filter(input => input.item.toLowerCase().includes(term)
            && (!category.value || input.category === category.value)
            && (!status.value || (input.voided ? 'voided' : input.balance.receipt_status) === status.value));
        const additional = inputs.filter(input => input.funding_source === 'association');
        renderInputs(find('inventory-saad'), filtered, true, shownSaad, saad.length
            ? 'No inputs match the filters.' : 'No SAAD-approved inputs have been recorded.');
        renderInputs(find('inventory-association'), additional, false, shownAssociation, 'No association-funded inputs have been recorded.');
    }

    function renderInputs(container, entries, isSaad, visible, message) {
        if (!entries.length) {
            container.replaceChildren(element('p', message, 'inventory-empty'));
            return;
        }
        const headers = ['Input / Category', isSaad ? 'Approved' : 'Funding Source', 'Accepted', 'Utilized', 'Available'];
        if (isSaad) headers.push('Delivery Progress');
        headers.push('Status');
        if (config.canViewHistory) headers.push('Actions');
        const rows = entries.slice(0, visible).map(input => inputRow(input, isSaad));
        container.replaceChildren(table(headers, rows, isSaad ? 'SAAD-approved inputs' : 'Association-funded inputs'));
        if (entries.length > visible) {
            const more = button('Show more inputs', () => {
                if (isSaad) shownSaad += pageSize;
                else shownAssociation += pageSize;
                renderInventory();
                container.querySelectorAll('tbody tr')[visible]?.querySelector('button')?.focus();
            });
            const footer = element('div', '', 'inventory-table-footer');
            footer.append(more);
            container.append(footer);
        }
    }

    function inputRow(input, isSaad) {
        const { balance, unit } = input;
        const item = element('div');
        item.append(element('strong', input.item), element('small', config.categories[input.category]));
        if (isSaad) {
            item.append(element('small', 'Verified excess · ' + quantity(balance.verified_excess, unit)));
            if (Number(balance.direct_excess)) item.append(element('small', 'Direct excess · ' + quantity(balance.direct_excess, unit)));
            if (Number(balance.held_excess)) item.append(element('small', 'Held for review · ' + quantity(balance.held_excess, unit)));
        }
        const row = [
            item,
            isSaad ? quantity(input.approved_quantity, unit) : 'Association-Funded',
            quantity(balance.received, unit),
            input.category === 'stocking_material' ? quantity(balance.utilized, unit) : '—',
            input.voided ? '—' : quantity(balance.available, unit),
        ];
        if (isSaad) {
            const percent = balance.saad_accomplishment_percent;
            const progress = element('div', '', 'inventory-progress');
            if (percent == null) progress.textContent = '—';
            else {
                const bar = element('progress');
                bar.max = 100;
                bar.value = Math.min(Number(percent), 100);
                bar.setAttribute('aria-label', 'Delivery progress for ' + input.item);
                progress.append(element('span', percent + '%'), bar);
            }
            row.push(progress);
        }
        const flags = element('div', '', 'inventory-flags');
        flags.append(badge(input.voided ? 'voided' : balance.receipt_status));
        if (!input.voided && balance.stocking_status) flags.append(badge(balance.stocking_status));
        row.push(flags);
        if (config.canViewHistory) {
            const actions = element('div', '', 'inventory-actions');
            if (config.canRecord && !input.voided) {
                const record = button('Record Receipt', event => openEditor('record', input, null, event.currentTarget), true);
                record.setAttribute('aria-label', 'Record Receipt for ' + input.item);
                actions.append(record);
            }
            const view = button('Receipt History', event => openHistory(input, event.currentTarget));
            view.setAttribute('aria-label', 'Receipt History for ' + input.item);
            actions.append(view);
            row.push(actions);
        }
        return row;
    }

    async function loadInventory(initial = null) {
        const state = find('inventory-state');
        state.textContent = 'Loading inventory…';
        find('retry-inventory').hidden = true;
        find('inventory-content').hidden = true;
        if (add) add.disabled = true;
        try {
            let result = initial ?? await getPage(config.inventory, 1);
            const records = [...result.data];
            while (result.next_page_url) {
                result = await getPage(config.inventory, result.current_page + 1);
                records.push(...result.data);
            }
            inputs = records;
            renderInventory();
            find('inventory-content').hidden = false;
            if (add) add.disabled = false;
            state.textContent = '';
        } catch (error) {
            state.textContent = error.message || readError();
            find('retry-inventory').hidden = false;
        }
    }

    function openHistory(input, trigger) {
        selectedHistory = input;
        historyFocus = trigger;
        find('history-success').hidden = true;
        find('history-input').textContent = [input.item, config.categories[input.category], input.unit].join(' · ');
        history.showModal();
        history.querySelector('h2').focus();
        loadHistory(1);
    }

    async function loadHistory(page) {
        const request = ++historyFetch;
        const input = selectedHistory;
        const state = find('history-state');
        const content = find('history-content');
        historyPage = page;
        content.replaceChildren();
        state.textContent = 'Loading receipt history…';
        find('retry-history').hidden = true;
        try {
            const result = await getPage(config.history.replace('INPUT_ID', input.id), page);
            if (historyFetch !== request) return;
            input.balance = result.balance;
            renderHistory(result, input);
            state.textContent = '';
        } catch (error) {
            if (historyFetch !== request) return;
            state.textContent = error.message || readError();
            find('retry-history').hidden = false;
        }
    }

    function renderHistory(result, input) {
        const { balance } = result;
        const totals = [
            ['Received', quantity(balance.received, input.unit)],
            ['Available', input.voided ? '—' : quantity(balance.available, input.unit)],
            ['Status', label(input.voided ? 'voided' : balance.receipt_status)],
        ];
        if (input.approved_quantity != null) {
            totals.unshift(['Approved', quantity(input.approved_quantity, input.unit)]);
            totals.push(['Verified excess', quantity(balance.verified_excess, input.unit)],
                ['Direct excess', quantity(balance.direct_excess, input.unit)], ['Held excess', quantity(balance.held_excess, input.unit)]);
            if (balance.saad_accomplishment_percent != null) {
                totals.splice(3, 0, ['Delivery Progress', balance.saad_accomplishment_percent + '%']);
            }
        }
        const resultSummary = metrics(element('dl', '', 'inventory-metrics'), totals);
        const panel = element('section', '', 'inventory-panel');
        const heading = element('header');
        heading.append(element('h3', 'Delivery Transactions'), element('p', 'Newest receipt dates first · Locked audit history'));
        panel.append(heading);
        if (result.data.length) {
            panel.append(table(
                ['Actual Date', 'Accepted', 'Received By', 'Recorded By', 'Capacity', 'Submitted (PH)', 'Status', 'Actions'],
                result.data.map(receipt => historyRow(input, receipt)), 'Delivery transactions',
            ));
        } else {
            panel.append(element('p', 'No delivery receipts have been recorded.', 'inventory-empty'));
        }
        if (result.prev_page_url || result.next_page_url) {
            const pagination = element('nav', '', 'inventory-table-footer');
            pagination.setAttribute('aria-label', 'Receipt history pages');
            if (result.prev_page_url) pagination.append(button('Previous', () => loadHistoryPage(result.current_page - 1)));
            pagination.append(element('span', 'Page ' + result.current_page));
            if (result.next_page_url) pagination.append(button('Next', () => loadHistoryPage(result.current_page + 1)));
            panel.append(pagination);
        }
        find('history-content').replaceChildren(resultSummary, panel);
    }

    function loadHistoryPage(page) {
        history.querySelector('h2').focus();
        loadHistory(page);
    }

    function historyRow(input, receipt) {
        const details = element('details', '', 'inventory-receipt-details');
        details.append(element('summary', 'Details'));
        const info = [['Receipt ID', receipt.id], ['Reported quantity', quantity(receipt.reported_quantity, input.unit)]];
        if (receipt.replaces_receipt_id) info.push(['Replaces receipt', receipt.replaces_receipt_id]);
        if (receipt.replacement_id) info.push(['Replacement receipt', receipt.replacement_id]);
        if (receipt.fallback_reason) info.push(['Fallback reason', receipt.fallback_reason]);
        if (receipt.excess_explanation) info.push(['Excess explanation', receipt.excess_explanation]);
        if (receipt.correction_reason) info.push(['Reason', receipt.correction_reason]);
        if (receipt.correction_lock) info.push(['Correction locked', receipt.correction_lock]);
        details.append(metrics(element('dl', '', 'inventory-receipt-audit'), info));
        const actions = element('div', '', 'inventory-actions');
        actions.append(details);
        if (receipt.can_correct) {
            const correct = button('Correct Receipt', event => openEditor('correct', input, receipt, event.currentTarget));
            correct.setAttribute('aria-label', 'Correct Receipt dated ' + deliveryDate(receipt.received_on));
            actions.append(correct);
        } else if (receipt.correction_lock) {
            actions.append(element('small', 'Correction locked'));
        }
        const state = receipt.excess_status;
        const flags = element('div', '', 'inventory-flags');
        if (state) {
            flags.append(badge(state), element('small', 'Excess · ' + quantity(receipt.excess_quantity, input.unit)));
        }
        const purchase = input.funding_source === 'association';
        if (receipt.replacement_exists) flags.append(badge('replaced'));
        else if (!state) flags.append(badge(!Number(receipt.quantity) ? 'withdrawn' : receipt.replaces_receipt_id ? 'replacement' : 'recorded'));
        const addAction = kind => actions.append(button(revisionLabels[kind], event => openEditor(kind, input, receipt, event.currentTarget)));
        if (!input.voided && !receipt.replacement_exists) {
            if (receipt.review_deferred) flags.append(element('small', 'Excess review available after resumption'));
            if (config.canReview && !receipt.review_deferred && state === 'pending') ['verify', 'correct_verify', 'return_excess'].forEach(addAction);
            if (config.canRevise && state === 'returned') addAction('resubmit');
            if (config.canRevise && ['pending', 'returned'].includes(state)) addAction('withdraw_excess');
            if (config.canRevise && purchase && Number(receipt.quantity)) {
                addAction('correct_purchase');
                if (!Number(input.balance.utilized)) addAction('withdraw_purchase');
            }
        }
        return [
            deliveryDate(receipt.received_on),
            quantity(receipt.quantity, input.unit),
            receipt.receiver_name,
            receipt.recorder_name || 'Recorder unavailable',
            receipt.covered_role ? label(receipt.covered_role) + ' Fallback' : receipt.replaces_receipt_id ? 'Revision' : 'Direct Recording',
            receipt.submitted_at ? submissionDate.format(new Date(receipt.submitted_at)) : '—',
            flags,
            actions,
        ];
    }

    function fields(key, enabled) {
        const fieldset = find(key);
        fieldset.hidden = !enabled;
        fieldset.disabled = !enabled;
    }

    function openEditor(kind, input, receipt, trigger) {
        if (pending) {
            resumeOperation(trigger);
            return;
        }
        action = { kind, input, receipt };
        returnFocus = trigger;
        find('inventory-success').hidden = true;
        find('history-success').hidden = true;
        form.reset();
        clearErrors();
        const additional = kind === 'additional';
        const correction = kind === 'correct';
        const revision = Object.hasOwn(revisionLabels, kind);
        const changesQuantity = ['correct_verify', 'resubmit', 'correct_purchase'].includes(kind);
        fields('receipt-fields', !revision || changesQuantity);
        for (const name of ['received_on', 'receiver_name']) {
            edit(name).disabled = revision;
            edit(name).closest('label').hidden = revision;
        }
        fields('new-input-fields', additional);
        fields('fallback-fields', !correction && config.fallback && (!revision || config.canRevise));
        fields('correction-fields', correction || (revision && kind !== 'verify'));
        find('reason-label').textContent = correction ? 'Reason for correction' : 'Reason for this change';
        fields('explanation-fields', false);
        find('receipt-legend').textContent = revision ? 'Updated quantity' : additional ? 'First Delivery Receipt' : correction ? 'Corrected Receipt' : 'Delivery Receipt';
        find('receipt-editor-title').textContent = revisionLabels[kind] ?? {
            record: 'Record Delivery Receipt',
            additional: 'Add Association-Funded Input',
            correct: 'Correct Delivery Receipt',
        }[kind];
        find('editor-subtitle').textContent = input
            ? input.item + ' · ' + (input.funding_source === 'saad' ? 'SAAD-Approved' : 'Association-Funded')
            : 'Association-Funded';
        find('quantity-label').textContent = (revision && kind !== 'correct_purchase' ? 'Excess only' : 'Quantity received') + (input ? ' (' + input.unit + ')' : '');
        renderEditorSummary(input, receipt);
        find('editor-notice').className = 'inventory-notice ' + (additional ? 'inventory-info' : 'inventory-warning');
        find('editor-notice').textContent = {
            verify: 'Accept the reported excess once. The original allocation stays unchanged.',
            correct_verify: 'Only the corrected excess will be added to accepted stock. Explain the difference.',
            return_excess: 'Tell the Secretary what to correct. The accepted portion remains usable.',
            resubmit: 'Enter just the corrected excess. It stays on hold until verified.',
            withdraw_excess: 'Only the held excess will be withdrawn. Accepted stock stays unchanged.',
            correct_purchase: 'Past stocking must remain covered on each stocking date. Linked expenses stay unchanged.',
            withdraw_purchase: 'Remove this unused receipt from stock. Linked expenses keep their own review history.',
            record: 'Saved receipts are locked. Check the delivery date, quantity and receiver before confirming.',
            additional: 'This input and its first receipt are saved together. They are excluded from SAAD-approved quantities and delivery accomplishment.',
            correct: 'This correction creates a replacement receipt and keeps the original in the audit history.',
        }[kind];
        if (changesQuantity) edit('quantity').value = receipt.excess_quantity ?? receipt.quantity;
        if (correction) {
            edit('quantity').value = receipt.quantity;
            edit('received_on').value = receipt.received_on;
            edit('receiver_name').value = receipt.receiver_name;
        }
        updateEditorState();
        warnExcess();
        editor.showModal();
        editor.scrollTop = 0;
        editor.querySelector('h2').focus();
    }

    function renderEditorSummary(input, receipt) {
        const summary = find('receipt-summary');
        const original = find('original-receipt');
        summary.hidden = !input || Boolean(receipt);
        original.hidden = !receipt;
        if (receipt) {
            original.replaceChildren(element('h3', 'Original Receipt'), metrics(element('dl', '', 'inventory-metrics'), [
                ['Accepted', quantity(receipt.quantity, input.unit)],
                ...(receipt.excess_status ? [['Excess', quantity(receipt.excess_quantity, input.unit)]] : []),
                ...(receipt.correction_reason ? [['Reason', receipt.correction_reason]] : []),
                ['Actual Date', deliveryDate(receipt.received_on)],
                ['Received By', receipt.receiver_name],
            ]));
        } else if (input) {
            const values = [['Previously Received', quantity(input.balance.received, input.unit)]];
            if (input.approved_quantity != null) {
                values.unshift(['Approved', quantity(input.approved_quantity, input.unit)]);
                values.push(['Remaining Approved', quantity(input.remaining_approved, input.unit)]);
            }
            values.push(['Unit of Measurement', input.unit]);
            metrics(summary, values);
        }
    }

    function warnExcess() {
        const remaining = action?.kind === 'record' ? action.input.remaining_approved : null;
        const entered = edit('quantity').value;
        find('excess-warning').hidden = remaining == null || !/^\d{1,13}(\.\d{1,3})?$/.test(entered)
            || thousandths(entered) <= thousandths(remaining);
        fields('explanation-fields', config.canReview && !find('excess-warning').hidden);
    }

    function thousandths(value) {
        const [whole, fraction = ''] = String(value).split('.');
        return BigInt(whole + fraction.padEnd(3, '0'));
    }

    function clearErrors() {
        find('form-errors').hidden = true;
        form.querySelectorAll('[aria-invalid]').forEach(field => {
            field.removeAttribute('aria-invalid');
            field.removeAttribute('aria-describedby');
        });
    }

    function showErrors(message, errors = {}) {
        const container = find('form-errors');
        container.id = 'receipt-editor-errors';
        container.replaceChildren(element('strong', message));
        const list = element('ul');
        Object.entries(errors).forEach(([name, messages]) => {
            const field = edit(name);
            if (field && !field.disabled) {
                field.setAttribute('aria-invalid', 'true');
                field.setAttribute('aria-describedby', container.id);
            }
            messages.forEach(detail => list.append(element('li', detail)));
        });
        if (list.childElementCount) container.append(list);
        container.hidden = false;
        container.focus();
    }

    function updateEditorState() {
        const locked = Boolean(pending);
        form.querySelectorAll('fieldset').forEach(fieldset => {
            fieldset.disabled = fieldset.hidden || locked || Boolean(fieldset.closest('[hidden]'));
        });
        const save = find('save-receipt');
        save.disabled = submitting;
        save.textContent = submitting ? 'Saving…' : locked ? 'Retry Submission' : revisionLabels[action.kind] ?? {
            record: 'Confirm & Lock Receipt', additional: 'Save Input and Receipt', correct: 'Confirm Correction',
        }[action.kind];
        find('close-editor').disabled = submitting;
        find('close-editor').textContent = locked ? 'Close' : 'Cancel';
        find('pending-operation').hidden = !locked;
    }

    function resumeOperation(trigger) {
        if (!pending || editor.open) return;
        returnFocus = trigger;
        editor.showModal();
        find('form-errors').focus();
    }

    async function submit(event) {
        event.preventDefault();
        if (submitting) return;
        clearErrors();
        if (!pending) {
            const { kind, input, receipt } = action;
            const data = Object.fromEntries(new FormData(form));
            delete data._token;
            if (input) data.unit = input.unit;
            if (!globalThis.crypto?.randomUUID) {
                showErrors('Open AssocMap over HTTPS or on localhost to submit a receipt.');
                return;
            }
            data.operation_key = crypto.randomUUID();
            const path = (config[kind] ?? config.revision.replace('ACTION', kind)).replace('INPUT_ID', input?.id ?? '').replace('RECEIPT_ID', receipt?.id ?? '');
            pending = { path, data, uncertain: false };
        }
        submitting = true;
        updateEditorState();
        try {
            const response = await fetch(pending.path, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': edit('_token').value },
                cache: 'no-store',
                body: JSON.stringify(pending.data),
                signal: AbortSignal.timeout(20000),
            });
            if (response.status === 201) {
                const result = await response.json();
                if (!result.id || !result.input_id) throw new Error();
                pending = null;
                editor.close();
                const message = {
                    record: result.excess_status === 'pending'
                        ? 'Accepted ' + quantity(result.accepted, action.input?.unit) + '. Held for review: ' + quantity(result.excess_quantity, action.input?.unit) + '.'
                        : 'Delivery receipt recorded.',
                    additional: 'Association-funded input and first receipt recorded.',
                    correct: 'Correction recorded. The original receipt is preserved.',
                }[action.kind] ?? 'Inventory updated. The original receipt is preserved.';
                find('inventory-success').textContent = message;
                find('inventory-success').hidden = false;
                if (history.open) {
                    find('history-success').textContent = message;
                    find('history-success').hidden = false;
                }
                await loadInventory();
                if (history.open) {
                    selectedHistory = inputs.find(item => item.id === selectedHistory.id) ?? selectedHistory;
                    await loadHistory(1);
                }
                if (history.open) history.querySelector('h2').focus();
                else (add ?? find('input-search')).focus();
                return;
            }
            if (response.status >= 500 || response.ok) throw new Error();
            const validation = response.status === 422 ? (await response.json()).errors : null;
            const message = response.status === 422 ? 'Review the receipt information.' :
                response.status === 429 ? 'Too many attempts. Wait a moment and try again.' : readError(response.status);
            if (!pending.uncertain) pending = null;
            if (config.canReview && action.kind === 'record' && validation?.excess_explanation) {
                fields('explanation-fields', true);
                find('excess-warning').hidden = false;
            }
            updateEditorState();
            showErrors(pending ? 'Save still unconfirmed. ' + message : message, validation ?? {});
        } catch {
            if (pending) {
                pending.uncertain = true;
                showErrors('Save unconfirmed. Check your connection and retry this same submission. It will use the original values and operation key.');
            }
        } finally {
            submitting = false;
            updateEditorState();
        }
    }

    [search, category, status].forEach(control => control.addEventListener(control === search ? 'input' : 'change', () => {
        shownSaad = pageSize;
        renderInventory();
    }));
    add?.addEventListener('click', event => openEditor('additional', null, null, event.currentTarget));
    find('retry-inventory').addEventListener('click', () => loadInventory());
    find('retry-history').addEventListener('click', () => loadHistory(historyPage));
    find('close-history').addEventListener('click', () => history.close());
    history.addEventListener('close', () => {
        historyFetch++;
        if (historyFocus?.isConnected) historyFocus.focus();
    });
    loadInventory(config.initial);
    if (!editor) return;

    find('close-editor').addEventListener('click', () => editor.close());
    editor.addEventListener('cancel', event => {
        if (submitting) event.preventDefault();
    });
    editor.addEventListener('close', () => {
        if (returnFocus?.isConnected) returnFocus.focus();
    });
    find('resume-operation').addEventListener('click', event => resumeOperation(event.currentTarget));
    edit('quantity').addEventListener('input', warnExcess);
    form.addEventListener('submit', submit);
    window.addEventListener('beforeunload', event => {
        if (pending) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
}
