import '../css/projects/inventory.css';
import '../css/projects/production.css';
import '../css/projects/finance.css';

const messages = {
    400: 'The request could not be read. Check the fields and try again.',
    401: 'Sign in again to continue.',
    403: 'Your current role is unable to complete this action.',
    404: 'This record is no longer available. Refresh the page to check its current state.',
    409: 'This record has changed. Refresh the page before submitting.',
    413: 'The upload exceeds the server limit. Select a smaller evidence file.',
    419: 'Your session expired. Sign in again to continue.',
    422: 'Check the submitted values.',
    429: 'Too many requests. Wait a moment before trying again.',
};

function formErrors(form, message, errors = {}) {
    const notice = form.querySelector('[data-finance-errors]');
    for (const control of form.querySelectorAll('[aria-invalid]')) {
        control.removeAttribute('aria-invalid');
        control.removeAttribute('aria-describedby');
    }
    notice.replaceChildren();
    notice.hidden = !message;
    if (!message) return;
    const summary = document.createElement('p');
    summary.textContent = message;
    notice.append(summary);
    const list = document.createElement('ul');
    for (const [name, details] of Object.entries(errors)) {
        const item = document.createElement('li');
        item.id = 'finance-error-' + list.children.length;
        item.textContent = details.join(' ');
        list.append(item);
        const field = form.elements.namedItem(name);
        if (field instanceof HTMLElement) {
            field.setAttribute('aria-invalid', 'true');
            field.setAttribute('aria-describedby', item.id);
        }
    }
    if (list.children.length) notice.append(list);
    notice.focus();
}

function configureChoices(form) {
    if (form.elements.category instanceof HTMLSelectElement && form.elements.input_id) {
        const update = () => {
            const category = form.elements.category.selectedOptions[0].dataset.inputCategory;
            const input = form.elements.input_id;
            for (const option of input.options) {
                option.hidden = option.disabled = Boolean(option.value && option.dataset.inputCategory !== category);
            }
            if (input.selectedOptions[0]?.disabled) input.value = '';
        };
        form.elements.category.addEventListener('change', update);
        update();
    }

    const funding = form.querySelector('[data-investment-mode]');
    if (!funding) return;
    const updateFunding = () => {
        for (const group of form.querySelectorAll('[data-investment-fields]')) {
            group.hidden = group.disabled = group.dataset.investmentFields !== funding.value;
        }
        const expense = form.elements.expense_id;
        for (const option of expense.options) {
            option.hidden = option.disabled = Boolean(option.value && option.dataset.incurredOn > form.elements.planned_on.value);
        }
        if (expense.selectedOptions[0]?.disabled) expense.value = '';
    };
    funding.addEventListener('change', updateFunding);
    form.elements.planned_on.addEventListener('input', updateFunding);
    updateFunding();
}

async function submission(form, originalValues) {
    const fields = new FormData(form);
    fields.delete('_token');
    if (fields.get('evidence') instanceof File && !fields.get('evidence').name) {
        fields.delete('evidence');
    }
    if (originalValues) {
        for (const [name, value] of originalValues) {
            if (name !== 'reason' && fields.get(name) === value) fields.delete(name);
        }
    }
    fields.set('operation_key', crypto.randomUUID());
    let body = JSON.stringify(Object.fromEntries(fields));
    let contentType = 'application/json';
    if (form.enctype === 'multipart/form-data') {
        const multipart = new Request(form.action, { method: 'POST', body: fields });
        contentType = multipart.headers.get('content-type');
        body = await multipart.blob();
    }
    return {
        path: form.action,
        expected: Number(form.dataset.expected),
        body,
        headers: {
            Accept: 'application/json',
            'Content-Type': contentType,
            'X-CSRF-TOKEN': form.elements._token.value,
        },
        uncertain: false,
    };
}

export function financeDrawer(root) {
    if (!root) return null;
    const dialog = root.querySelector('[data-finance-drawer]');
    const content = dialog.querySelector('[data-finance-content]');
    const title = dialog.querySelector('[data-finance-title]');
    const context = dialog.querySelector('[data-finance-context]');
    const defaultContext = context.textContent;
    const notice = root.querySelector('[data-finance-pending]');
    let pending;
    let busy = false;
    let harvest;
    let returnToHarvest;
    let opener;
    let mode;
    let originalValues;
    const detail = dialog.hasAttribute('data-finance-detail');

    function controls() {
        const form = content.querySelector('[data-finance-form]');
        if (form) {
            form.querySelector('[data-finance-fields]').disabled = busy || Boolean(pending);
            const submit = form.querySelector('[data-finance-submit]');
            submit.disabled = busy;
            submit.textContent = busy ? 'Saving…' : pending ? 'Retry original submission' : submit.dataset.label;
            form.querySelector('[data-finance-back]').disabled = busy || Boolean(pending);
        }
        dialog.querySelector('[data-finance-close]').disabled = busy;
        notice.hidden = !pending || dialog.open;
    }

    function open(next) {
        if (pending && mode !== next) {
            if (!dialog.open) dialog.showModal();
            controls();
            dialog.querySelector('[data-finance-submit]').focus();
            return;
        }
        const template = root.querySelector(`[data-finance-template="${next}"]`);
        if (!template) return;
        if (!pending) {
            mode = next;
            title.textContent = template.dataset.title;
            context.textContent = template.dataset.context ?? harvest?.context ?? defaultContext;
            content.replaceChildren(template.content.cloneNode(true));
            const form = content.querySelector('form');
            if (form) {
                form.querySelector('[data-finance-submit]').dataset.label = form.querySelector('[data-finance-submit]').textContent;
                if (harvest) {
                    form.action = form.action.replace('CYCLE_ID', harvest.cycle).replace('HARVEST_ID', harvest.id);
                    form.querySelector('input[type="date"]').min = harvest.date;
                    form.querySelector('input[type="number"]').max = harvest.available;
                    form.querySelector('[data-finance-harvest-date]').textContent = harvest.dateLabel;
                    form.querySelector('[data-finance-available]').textContent = harvest.availableLabel;
                }
                configureChoices(form);
                originalValues = next === 'correct' ? new FormData(form) : null;
            }
        }
        if (!dialog.open) dialog.showModal();
        dialog.scrollTop = 0;
        controls();
        if (pending) dialog.querySelector('[data-finance-submit]').focus();
        else title.focus();
    }

    function dismiss() {
        if (busy) return;
        dialog.close();
    }

    root.addEventListener('click', event => {
        const trigger = event.target.closest('[data-finance-open]');
        if (trigger && root.contains(trigger)) {
            if (!dialog.open) opener = trigger;
            open(trigger.dataset.financeOpen);
        }
        if (event.target.closest('[data-finance-close]')) dismiss();
        if (event.target.closest('[data-finance-back]')) {
            if (detail) open('detail');
            else dismiss();
        }
        if (event.target.closest('[data-finance-resume]')) open(mode);
    });

    dialog.addEventListener('cancel', event => {
        if (busy) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        controls();
        if (pending) {
            notice.querySelector('button').focus();
            return;
        }
        if (detail) {
            const url = new URL(location.href);
            const id = url.searchParams.get('finance_entry');
            url.searchParams.delete('finance_entry');
            history.replaceState(history.state, '', url);
            if (id) root.querySelector(`[data-finance-entry="${CSS.escape(id)}"]`)?.focus();
        }
        const back = returnToHarvest;
        returnToHarvest = null;
        harvest = null;
        if (back) back();
        else opener?.focus();
    });

    window.addEventListener('beforeunload', event => {
        if (!pending && !busy) return;
        event.preventDefault();
        event.returnValue = '';
    });

    dialog.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy) return;
        const form = event.target;
        const file = form.elements.evidence?.files[0];
        if (!pending && file && file.size > Number(form.elements.evidence.dataset.maxBytes)) {
            formErrors(form, 'Select a smaller evidence file.', { evidence: ['The selected file exceeds the upload limit.'] });
            return;
        }

        busy = true;
        formErrors(form, '');
        try {
            if (!pending) {
                const payload = submission(form, originalValues);
                controls();
                pending = await payload;
            }
            controls();
            const response = await fetch(pending.path, {
                method: 'POST',
                headers: pending.headers,
                body: pending.body,
                cache: 'no-store',
                redirect: 'manual',
                signal: AbortSignal.timeout(15000),
            });
            if (response.type === 'opaqueredirect') {
                if (!pending.uncertain) pending = null;
                formErrors(form, 'Sign in again to continue.');
                return;
            }
            if (response.status === pending.expected) {
                if (response.status === 201 && !(await response.json()).id) throw new Error('Missing confirmation');
                pending = null;
                busy = false;
                const address = new URL(location.href);
                if (mode === 'verify' || mode === 'return') {
                    address.searchParams.delete('finance_entry');
                }
                if (address.href !== location.href) history.replaceState(history.state, '', address);
                location.reload();
                return;
            }
            if (!messages[response.status]) throw new Error('Confirmation unavailable');
            const errors = response.status === 422 ? (await response.json()).errors : {};
            if (!pending.uncertain) pending = null;
            const prefix = pending ? 'Save still unconfirmed. ' : '';
            formErrors(form, prefix + messages[response.status], errors);
        } catch {
            if (pending) pending.uncertain = true;
            formErrors(form, pending
                ? 'Save unconfirmed. Check your connection, then retry the original submission.'
                : 'The submission could not be prepared. Try again.');
        } finally {
            busy = false;
            controls();
        }
    });

    if (detail) open('detail');
    return {
        allocation(next, record, back) {
            if (!pending) {
                harvest = record;
                returnToHarvest = back;
            }
            open(pending ? mode : next);
        },
    };
}

document.querySelectorAll('[data-finance-workspace]').forEach(financeDrawer);

window.addEventListener('pageshow', event => {
    if (event.persisted && document.querySelector('[data-finance-workspace], [data-harvest-finance]')) location.reload();
});
