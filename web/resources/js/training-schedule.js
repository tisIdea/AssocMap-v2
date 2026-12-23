import '../css/projects/inventory.css';
import { prepareProjectWrite, sendProjectWrite } from './project-write.js';

document.querySelectorAll('[data-training-open]').forEach((button) => {
    button.addEventListener('click', () => document.getElementById(button.dataset.trainingOpen).showModal());
    button.disabled = false;
});
document.querySelectorAll('[data-training-offline-dialog]').forEach((dialog) => {
    dialog.addEventListener('close', () => {
        if (!navigator.onLine) window.dispatchEvent(new Event('offline'));
    });
});
document.querySelectorAll('[data-training-close]').forEach((button) => {
    button.addEventListener('click', () => button.closest('dialog').close());
});

const dayDrawer = document.getElementById('schedule-day-drawer');
if (dayDrawer) {
    const dayTitle = document.getElementById('schedule-day-title');
    const dayContent = dayDrawer.querySelector('[data-schedule-day-content]');
    document.querySelectorAll('[data-schedule-day-open]').forEach((button) => {
        const template = document.getElementById('schedule-day-' + button.dataset.scheduleDayOpen);
        button.addEventListener('click', () => {
            dayTitle.textContent = template.dataset.title;
            dayContent.replaceChildren(template.content.cloneNode(true));
            dayDrawer.showModal();
            dayTitle.focus();
        });
        button.disabled = false;
    });
}

const filters = document.querySelector('[data-training-filters]');
filters?.elements.association?.addEventListener('change', () => {
    filters.elements.project.value = '';
});

function showReview(summary, values) {
    summary.replaceChildren();
    for (const [label, value] of values) {
        const group = document.createElement('div');
        const term = document.createElement('dt');
        const detail = document.createElement('dd');
        term.textContent = label;
        detail.textContent = value;
        group.append(term, detail);
        summary.append(group);
    }
}

document.querySelectorAll('[data-training-form]').forEach((form) => {
    const fields = form.querySelector('[data-training-fields]');
    const review = form.querySelector('[data-training-review]');
    const back = form.querySelector('[data-training-back]');
    const submit = form.querySelector('[data-training-submit]');
    const retry = form.querySelector('[data-training-retry]');
    const error = form.querySelector('[data-training-error]');
    const progress = form.querySelector('[data-training-progress]');
    const uncertain = form.querySelector('[data-training-uncertain]');
    const offline = form.querySelector('[data-training-offline]');
    const association = form.querySelector('[data-training-association]');
    const project = form.querySelector('[data-training-project]');
    let pending = null;
    let busy = false;

    function filterProjects() {
        for (const option of project.options) {
            option.hidden = option.disabled = option.dataset.association !== association.value;
        }
        if (!project.selectedOptions[0] || project.selectedOptions[0].disabled) {
            project.value = Array.from(project.options).find((option) => !option.disabled)?.value ?? '';
        }
    }

    if (association) {
        association.addEventListener('change', filterProjects);
        filterProjects();
    }

    function reflectState() {
        offline.hidden = navigator.onLine;
        form.closest('dialog').toggleAttribute('data-training-disconnected', !navigator.onLine);
        progress.hidden = !busy || !navigator.onLine;
        uncertain.hidden = !pending?.uncertain;
        retry.disabled = busy || !navigator.onLine;
        submit.disabled = busy || Boolean(pending?.uncertain) || !navigator.onLine;
        fields.disabled = busy || Boolean(pending?.uncertain);
        for (const close of form.closest('dialog').querySelectorAll('[data-training-close]')) {
            close.disabled = busy;
        }
        if (back) back.disabled = busy || Boolean(pending?.uncertain);
    }

    function showErrors(messages) {
        error.replaceChildren();
        const list = document.createElement('ul');
        for (const message of messages) {
            const item = document.createElement('li');
            item.textContent = message;
            list.append(item);
        }
        error.append(list);
        error.hidden = false;
        error.focus();
    }

    function editing() {
        if (!review) return;
        fields.hidden = false;
        review.hidden = back.hidden = true;
        submit.textContent = 'Review details';
        fields.querySelector('select, input')?.focus();
    }

    async function save() {
        if (!pending || busy || !navigator.onLine) return;
        busy = true;
        error.hidden = true;
        reflectState();
        try {
            const response = await sendProjectWrite(pending);
            const isJson = response.headers.get('content-type')?.includes('application/json');
            if (response.status === pending.expected && isJson) {
                const { id } = await response.json();
                if (typeof id !== 'string') throw new Error('Missing confirmation');
                const refresh = new URL(form.dataset.refresh, window.location.origin);
                refresh.searchParams.set('training', id);
                if (pending.date) refresh.searchParams.set('date', pending.date);
                if (project && refresh.searchParams.has('project')) refresh.searchParams.set('project', project.value);
                refresh.searchParams.set('type', 'trainings');
                refresh.hash = 'training-details';
                if (refresh.href === window.location.href) window.location.reload();
                else window.location.assign(refresh);
                return;
            }
            if (![401, 403, 404, 419, 422, 429].includes(response.status)) throw new Error('Uncertain result');
            const payload = isJson ? await response.json() : {};
            pending = null;
            editing();
            const message = response.status === 419 ? 'Your session expired. Reload the calendar and sign in again.'
                : response.status === 429 ? 'Too many requests. Wait a minute before trying again.'
                    : 'Changes could not be saved. Check your access and refresh the calendar.';
            showErrors(payload.errors ? Object.values(payload.errors).flat() : [message]);
        } catch {
            pending.uncertain = true;
        } finally {
            busy = false;
            reflectState();
            if (pending?.uncertain) retry.focus();
        }
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || pending?.uncertain || !navigator.onLine) return;
        const data = new FormData(form);
        if (review && review.hidden) {
            const selected = project.selectedOptions[0];
            if (!selected?.dataset.action) return;
            form.action = selected.dataset.action;
            showReview(review.querySelector('[data-training-summary]'), [
                ['Association', association.selectedOptions[0].textContent.trim()],
                ['Project', selected.textContent.trim()],
                ['Training', data.get('title')],
                ['Date', data.get('scheduled_on')],
                ['Time (PHT)', data.get('scheduled_time')],
                ['Venue', data.get('venue')],
                ['Objectives', data.get('description')],
            ]);
            fields.hidden = true;
            review.hidden = back.hidden = false;
            error.hidden = true;
            submit.textContent = submit.dataset.confirmLabel;
            review.querySelector('h3').focus();
            return;
        }
        try {
            pending = await prepareProjectWrite(form, data, review ? 201 : 200);
            pending.date = data.get('scheduled_on');
        } catch {
            showErrors(['The request could not be prepared. Reload Schedules over a secure connection.']);
            return;
        }
        await save();
    });
    back?.addEventListener('click', editing);
    retry.addEventListener('click', save);
    form.closest('dialog').addEventListener('cancel', (event) => {
        if (busy) event.preventDefault();
    });
    window.addEventListener('online', reflectState);
    window.addEventListener('offline', reflectState);
    reflectState();
});
