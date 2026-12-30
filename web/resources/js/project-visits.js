import '../css/projects/inventory.css';
import '../css/projects/continuation.css';
import '../css/projects/visits.css';
import { prepareProjectWrite, sendProjectWrite } from './project-write';

const writeMessages = {
    401: 'Sign in again to continue.',
    403: 'Your current assignment does not allow this action.',
    404: 'This project or assignment is unavailable. Return to the project to check its current state.',
    419: 'Your session expired. Sign in again to continue.',
    422: 'Check the report fields before confirming again.',
    429: 'Too many requests. Wait a moment before trying again.',
};

function showVisitErrors(form, message, fields = {}) {
    const area = form.querySelector('[data-visit-validation]');
    for (const control of form.querySelectorAll('[aria-invalid]')) {
        control.removeAttribute('aria-invalid');
        control.removeAttribute('aria-describedby');
    }
    area.replaceChildren();
    area.hidden = !message;
    if (!message) return;

    const summary = document.createElement('p');
    summary.textContent = message;
    area.append(summary);
    const list = document.createElement('ul');
    for (const [name, details] of Object.entries(fields)) {
        const error = document.createElement('li');
        error.id = 'visit-validation-' + list.children.length;
        error.textContent = details.join(' ');
        list.append(error);
        const control = form.elements.namedItem(name);
        if (control instanceof HTMLElement) {
            control.setAttribute('aria-invalid', 'true');
            control.setAttribute('aria-describedby', error.id);
        }
    }
    if (list.children.length) area.append(list);
    area.focus();
}

function visitReports(root) {
    const drawer = root.querySelector('[data-continuation-drawer]');
    const title = drawer.querySelector('[data-continuation-title]');
    const content = drawer.querySelector('[data-continuation-content]');
    const success = root.querySelector('[data-visit-success]');
    const review = root.querySelector('[data-visit-review]');
    const back = review?.querySelector('[data-visit-back]');
    const confirm = review?.querySelector('[data-visit-confirm]');
    const confirmationError = review?.querySelector('[data-visit-confirm-error]');
    let opener;
    let pending;
    let reviewedFields;
    let busy = false;
    let returnToReviewButton = true;

    const recorded = history.state?.visitRecorded === true;
    if (recorded) {
        success.hidden = false;
        const state = { ...history.state };
        delete state.visitRecorded;
        history.replaceState(state, '', location.href);
    }

    function open(mode) {
        const template = root.querySelector('[data-visit-template="' + mode + '"]');
        title.textContent = template.dataset.title;
        content.replaceChildren(template.content.cloneNode(true));
        if (mode === 'detail' && recorded) content.querySelector('.inventory-dialog-body').prepend(success);
        if (mode === 'record') {
            const { visit_date: date, follow_up_date: followUp } = content.querySelector('form').elements;
            const dateHint = content.querySelector('[data-visit-date-hint]').textContent;
            date.addEventListener('input', () => {
                const { rangeUnderflow, rangeOverflow } = date.validity;
                date.setCustomValidity(rangeUnderflow || rangeOverflow ? dateHint : '');
                followUp.min = date.value || date.min;
            });
        }
        drawer.showModal();
        title.focus();
    }

    root.addEventListener('click', event => {
        const trigger = event.target.closest('[data-visit-open]');
        if (trigger) {
            opener = trigger;
            open('record');
        }
        if (event.target.closest('[data-continuation-close], [data-visit-detail-close]')) {
            event.preventDefault();
            drawer.close();
        }
    });

    drawer.addEventListener('close', () => {
        if (success.parentElement !== root) root.querySelector('header').after(success);
        const url = new URL(location.href);
        const visit = url.searchParams.get('visit');
        if (visit) {
            url.searchParams.delete('visit');
            history.replaceState(history.state, '', url);
        }
        const link = visit && root.querySelector('[data-visit-link="' + CSS.escape(visit) + '"]');
        (opener ?? (link || root.querySelector('h2'))).focus();
        opener = null;
    });

    drawer.addEventListener('submit', event => {
        event.preventDefault();
        const form = event.target;
        showVisitErrors(form);
        const fields = new FormData(form);
        const requiredText = ['observations', 'recommendations'].filter(name => !fields.get(name).trim());
        if (requiredText.length) {
            showVisitErrors(form, 'Enter observations and recommendations.', Object.fromEntries(
                requiredText.map(name => [name, ['Enter text beyond whitespace.']]),
            ));
            return;
        }

        reviewedFields = fields;
        returnToReviewButton = true;
        for (const value of review.querySelectorAll('[data-visit-value]')) {
            value.textContent = fields.get(value.dataset.visitValue) || 'No follow-up scheduled';
        }
        confirmationError.hidden = true;
        review.showModal();
        review.querySelector('h2').focus();
    });

    function reviewControls() {
        confirm.disabled = busy;
        back.disabled = busy || Boolean(pending);
        confirm.textContent = busy ? 'Saving…' : pending ? 'Retry original submission' : 'Confirm and Save';
    }

    back?.addEventListener('click', () => review.close());
    review?.addEventListener('cancel', event => {
        if (busy || pending) event.preventDefault();
    });
    review?.addEventListener('close', () => {
        reviewedFields = null;
        if (returnToReviewButton) content.querySelector('button[type="submit"]')?.focus();
    });

    function unconfirmed(message) {
        confirmationError.textContent = message;
        confirmationError.hidden = false;
        confirmationError.focus();
    }

    confirm?.addEventListener('click', async () => {
        if (busy) return;
        busy = true;
        reviewControls();
        confirmationError.hidden = true;
        const form = content.querySelector('form');
        try {
            pending ??= await prepareProjectWrite(form, reviewedFields, 201);
            const response = await sendProjectWrite(pending);
            if (response.status === pending.expected) {
                const { id } = await response.json();
                if (!id) throw new Error('Missing report confirmation');
                pending = null;
                busy = false;
                const url = new URL(location.href);
                url.searchParams.set('visit', id);
                history.replaceState({ ...history.state, visitRecorded: true }, '', url);
                location.reload();
                return;
            }

            const status = response.type === 'opaqueredirect' ? 401 : response.status;
            const message = writeMessages[status];
            if (!message) throw new Error('Confirmation unavailable');
            const fields = status === 422 ? (await response.json()).errors : {};
            if (pending.uncertain) {
                unconfirmed('Save still unconfirmed. ' + message);
                return;
            }

            pending = null;
            returnToReviewButton = false;
            review.close();
            showVisitErrors(form, message, fields);
        } catch {
            if (pending) {
                pending.uncertain = true;
                unconfirmed('Save unconfirmed. Check your connection and retry the original submission.');
            } else {
                unconfirmed('The report could not be prepared. Try again.');
            }
        } finally {
            busy = false;
            reviewControls();
        }
    });

    window.addEventListener('beforeunload', event => {
        if (!pending && !busy) return;
        event.preventDefault();
        event.returnValue = '';
    });

    if (root.hasAttribute('data-visit-initial-detail')) open('detail');
}

document.querySelectorAll('[data-project-visits]').forEach(visitReports);
window.addEventListener('pageshow', event => {
    if (event.persisted && document.querySelector('[data-project-visits]')) location.reload();
});
