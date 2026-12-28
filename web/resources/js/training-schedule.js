import '../css/projects/inventory.css';
import '../css/projects/trainings.css';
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

const trainingList = document.querySelector('[data-training-list]');
if (trainingList) {
    const tabs = document.querySelector('.project-training-tabs');
    const active = tabs.querySelector('[aria-current="page"]');
    tabs.scrollLeft = active.offsetLeft - tabs.offsetLeft - (tabs.clientWidth - active.offsetWidth) / 2;
    const detail = trainingList.querySelector('[data-training-detail]');
    const loading = trainingList.querySelector('[data-training-loading]');
    const filters = trainingList.querySelector('form[role="search"]');
    const showLoading = () => { loading.hidden = false; };
    filters.addEventListener('submit', showLoading);
    filters.elements.to.min = filters.elements.from.value;
    filters.elements.from.addEventListener('change', () => {
        filters.elements.to.min = filters.elements.from.value;
    });
    trainingList.addEventListener('click', (event) => {
        if (event.target.closest('a') && !event.ctrlKey && !event.metaKey && !event.shiftKey) showLoading();
    });
    window.addEventListener('pageshow', () => { loading.hidden = true; });
    if (detail) {
        const opener = trainingList.querySelector('[data-training-id="' + detail.dataset.trainingDetail + '"]');
        detail.addEventListener('close', () => {
            history.replaceState(history.state, '', trainingList.dataset.trainingList);
            (opener ?? document.getElementById('project-training-title')).focus();
        });
        detail.showModal();
    }
}

for (const dialog of document.querySelectorAll('dialog.training-drawer:not(#schedule-day-drawer)')) {
    dialog.addEventListener('click', (event) => {
        if (event.target !== dialog || dialog.querySelector('[data-training-close]:disabled')) return;
        const rect = dialog.getBoundingClientRect();
        if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) {
            dialog.close();
        }
    });
}

const dayDrawer = document.getElementById('schedule-day-drawer');
if (dayDrawer) {
    const dayTitle = document.getElementById('schedule-day-title');
    const dayContent = dayDrawer.querySelector('[data-schedule-day-content]');
    let opener;
    const schedule = dayDrawer.closest('.schedule-workspace');
    for (const button of schedule.querySelectorAll('[data-schedule-day-open]')) button.disabled = false;

    schedule.addEventListener('click', (event) => {
        const button = event.target.closest('[data-schedule-day-open]');
        if (!button) return;
        opener = button;
        const day = button.dataset.scheduleDayOpen;
        const template = document.getElementById('schedule-day-' + day);
        schedule.querySelector('.schedule-day-selected')?.classList.remove('schedule-day-selected');
        schedule.querySelector(`[data-calendar-date="${day}"]`)?.classList.add('schedule-day-selected');
        dayTitle.textContent = new Intl.DateTimeFormat('en-US', {
            dateStyle: 'full', timeZone: 'Asia/Manila',
        }).format(new Date(day + 'T00:00:00+08:00'));
        dayContent.replaceChildren(template ? template.content.cloneNode(true) : 'No activities on this date.');
        const selected = Array.from(dayContent.children).find((entry) => entry.dataset.activity === button.dataset.activity);
        selected?.classList.add('schedule-activity-selected');
        dayDrawer.showModal();
        dayContent.scrollTop = 0;
        if (selected) {
            dayContent.scrollTop = selected.getBoundingClientRect().top - dayContent.getBoundingClientRect().top - 12;
        }
        (selected ?? dayTitle).focus({ preventScroll: true });
    });
    dayDrawer.addEventListener('click', (event) => {
        if (event.target !== dayDrawer) return;
        const rect = dayDrawer.getBoundingClientRect();
        if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) {
            dayDrawer.close();
        }
    });
    dayDrawer.addEventListener('close', () => {
        dayContent.replaceChildren();
        opener?.focus({ preventScroll: true });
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
    let saved = false;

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

    function editing(focus = true) {
        if (!review) return;
        fields.hidden = false;
        review.hidden = back.hidden = true;
        submit.textContent = 'Review details';
        if (focus) fields.querySelector('select, input')?.focus();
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
                saved = true;
                if (trainingList) {
                    window.location.replace(trainingList.dataset.trainingList);
                    return;
                }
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
            busy = saved;
            reflectState();
            if (pending?.uncertain) retry.focus();
        }
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || pending?.uncertain || !navigator.onLine) return;
        const data = new FormData(form);
        if (review && review.hidden) {
            const selected = project?.selectedOptions[0];
            const context = form.querySelectorAll('[data-training-context] dd');
            if (project) {
                if (!selected?.dataset.action) return;
                form.action = selected.dataset.action;
            }
            showReview(review.querySelector('[data-training-summary]'), [
                ['Association', association?.selectedOptions[0].textContent.trim() ?? context[0].textContent],
                ['Project', selected?.textContent.trim() ?? context[1].textContent],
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
            if (trainingList) pending.headers['X-Project-Tab'] = 'trainings';
            pending.date = data.get('scheduled_on');
        } catch {
            showErrors(['The request could not be prepared. Reload Schedules over a secure connection.']);
            return;
        }
        await save();
    });
    form.closest('dialog').addEventListener('close', () => {
        if (busy || pending?.uncertain) return;
        form.reset();
        if (association) filterProjects();
        error.hidden = true;
        editing(false);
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
