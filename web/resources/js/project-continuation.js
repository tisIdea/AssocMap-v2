import '../css/projects/inventory.css';
import '../css/projects/continuation.css';
import { prepareProjectWrite, sendProjectWrite } from './project-write';

const errors = {
    400: 'The request could not be read. Check your entries and try again.',
    401: 'Your session ended. Sign in again before continuing.',
    403: 'Your current role cannot perform this action.',
    404: 'This record is unavailable. Refresh to check its current state.',
    409: 'This record has changed. Refresh to check its current state.',
    413: 'The upload exceeds the serving limit. Choose fewer or smaller photos.',
    419: 'Your session expired. Sign in again before continuing.',
    422: 'Check the fields below.',
    429: 'Too many requests. Wait a moment before trying again.',
};

function showErrors(form, message = '', fields = {}) {
    const region = form.querySelector('[data-continuation-errors]');
    form.querySelectorAll('[aria-invalid]').forEach(control => {
        control.removeAttribute('aria-invalid');
        control.removeAttribute('aria-describedby');
    });
    region.replaceChildren();
    region.hidden = !message;
    if (!message) return;

    const summary = document.createElement('p');
    summary.textContent = message;
    region.append(summary);
    const list = document.createElement('ul');
    for (const [name, details] of Object.entries(fields)) {
        const error = document.createElement('li');
        error.id = 'continuation-error-' + list.children.length;
        error.textContent = details.join(' ');
        list.append(error);

        let controls = [form.elements.namedItem(name)];
        if (name === 'photos' || name.startsWith('photos.')) {
            controls = Array.from(form.querySelectorAll('[data-photo-files], [data-photo-camera]'));
        } else if (name.endsWith('_id')) {
            controls = [form.querySelector('[data-reference-choice]')];
        }
        for (const control of controls) {
            control?.setAttribute('aria-invalid', 'true');
            control?.setAttribute('aria-describedby', error.id);
        }
    }
    if (list.children.length) region.append(list);
    region.focus();
}

function referencePicker(container) {
    const type = container.querySelector('[data-reference-type]');
    const choice = container.querySelector('[data-reference-choice]');
    const results = container.querySelector('[data-reference-results]');
    const state = container.querySelector('[data-reference-state]');
    const previous = container.querySelector('[data-reference-previous]');
    const next = container.querySelector('[data-reference-next]');
    const retry = container.querySelector('[data-reference-retry]');
    let page = 1;
    let request;
    let selected;

    async function load() {
        request?.abort();
        const current = new AbortController();
        request = current;
        results.hidden = !type.value;
        state.textContent = '';
        if (!type.value) return;

        choice.disabled = previous.disabled = next.disabled = true;
        retry.hidden = true;
        choice.replaceChildren(new Option(selected?.label ?? 'No linked record', selected?.value ?? ''));
        state.textContent = 'Loading related records…';
        const url = new URL(container.dataset.continuationReference, location.origin);
        url.searchParams.set('reference', type.value);
        url.searchParams.set('reference_page', page);
        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' }, cache: 'no-store', redirect: 'manual',
                signal: AbortSignal.any([current.signal, AbortSignal.timeout(15000)]),
            });
            if (!response.ok) throw new Error(errors[response.status] ?? 'Records could not be loaded.');
            const { data, has_more: more } = await response.json();
            if (current.signal.aborted) return;
            choice.replaceChildren(new Option('No linked record', ''));
            if (selected && !data.some(record => record.id === selected.value)) {
                choice.add(new Option(selected.label, selected.value));
            }
            for (const record of data) choice.add(new Option(record.label, record.id));
            choice.value = selected?.value ?? '';
            choice.disabled = false;
            previous.disabled = page === 1;
            next.disabled = !more;
            state.textContent = data.length ? 'Related records page ' + page : 'No authorized records on this page.';
        } catch (error) {
            if (current.signal.aborted) return;
            state.textContent = error.name === 'TimeoutError' ? 'Loading took too long.' : (error.message || 'Records could not be loaded.');
            retry.hidden = false;
            previous.disabled = page === 1;
        }
    }

    type.addEventListener('change', () => {
        selected = undefined;
        page = 1;
        load();
    });
    choice.addEventListener('change', () => {
        selected = choice.value ? { value: choice.value, label: choice.selectedOptions[0].textContent } : undefined;
    });
    previous.addEventListener('click', () => { page -= 1; load(); });
    next.addEventListener('click', () => { page += 1; load(); });
    retry.addEventListener('click', load);

    return fields => {
        if (selected) fields.set(type.value, selected.value);
    };
}

function issuePhotos(container) {
    const list = container.querySelector('[data-photo-list]');
    const state = container.querySelector('[data-photo-state]');
    const photos = [];
    const maxBytes = Number(container.dataset.maxBytes);

    function render() {
        list.replaceChildren();
        photos.forEach((file, index) => {
            const row = document.createElement('li');
            const name = document.createElement('span');
            name.textContent = file.name;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'workspace-button workspace-button-secondary';
            remove.textContent = 'Remove';
            remove.setAttribute('aria-label', 'Remove ' + file.name);
            remove.addEventListener('click', () => {
                photos.splice(index, 1);
                render();
                (list.children[index]?.querySelector('button') ?? container.querySelector('[data-photo-files]')).focus();
                state.textContent = 'Photo removed.';
            });
            row.append(name, remove);
            list.append(row);
        });
    }

    for (const input of container.querySelectorAll('input[type="file"]')) {
        input.addEventListener('change', () => {
            const warnings = [];
            for (const file of input.files) {
                if (photos.length === 5) {
                    warnings.push('Attach up to five photos.');
                    break;
                }
                if (!file.size || file.size > maxBytes) {
                    warnings.push(file.name + ' exceeds the file size limit or is empty.');
                    continue;
                }
                if (!/\.(jpe?g|png|webp)$/i.test(file.name)) {
                    warnings.push('Choose JPG, PNG or WebP photos.');
                    continue;
                }
                photos.push(file);
            }
            input.value = '';
            render();
            state.textContent = warnings.join(' ') || photos.length + ' selected.';
        });
    }

    container.querySelector('[data-photo-camera]').addEventListener('cancel', () => {
        state.textContent = 'Choose a photo file instead, or continue without photos.';
    });

    return fields => photos.forEach(file => fields.append('photos[]', file));
}

function continuation(root) {
    const dialog = root.querySelector('[data-continuation-drawer]');
    const content = dialog.querySelector('[data-continuation-content]');
    const title = dialog.querySelector('[data-continuation-title]');
    const notice = root.querySelector('[data-continuation-pending]');
    const success = root.querySelector('[data-continuation-success]');
    let pending;
    let busy = false;
    let opener;
    let mode;
    let appendReference;
    let appendPhotos;

    if (history.state?.continuationSaved) {
        success.textContent = 'Changes saved.';
        success.hidden = false;
        const state = { ...history.state };
        delete state.continuationSaved;
        history.replaceState(state, '', location.href);
    }

    function controls() {
        const form = content.querySelector('form');
        if (form) {
            form.querySelector('[data-continuation-fields]').disabled = busy || Boolean(pending);
            const submit = form.querySelector('[data-continuation-submit]');
            submit.disabled = busy;
            submit.textContent = busy ? 'Saving…' : pending ? 'Retry original submission' : submit.dataset.label;
            form.querySelector('[data-continuation-cancel]').disabled = busy || Boolean(pending);
        }
        dialog.querySelector('[data-continuation-close]').disabled = busy;
        notice.hidden = !pending || dialog.open;
    }

    function open(next) {
        if (!pending) {
            const template = root.querySelector('[data-continuation-template="' + CSS.escape(next) + '"]');
            if (!template) return;

            mode = next;
            title.textContent = template.dataset.title;
            content.replaceChildren(template.content.cloneNode(true));
            const submit = content.querySelector('[data-continuation-submit]');
            if (submit) submit.dataset.label = submit.textContent;
            const reference = content.querySelector('[data-continuation-reference]');
            const photos = content.querySelector('[data-continuation-photos]');
            appendReference = reference ? referencePicker(reference) : undefined;
            appendPhotos = photos ? issuePhotos(photos) : undefined;
        }
        if (!dialog.open) dialog.showModal();
        controls();
        if (pending) content.querySelector('[data-continuation-submit]').focus();
        else title.focus();
    }

    root.addEventListener('click', event => {
        const trigger = event.target.closest('[data-continuation-open]');
        const cancel = event.target.closest('[data-continuation-cancel]');
        if (trigger) {
            if (!dialog.open) opener = trigger;
            open(trigger.dataset.continuationOpen);
        }
        if (cancel?.dataset.continuationCancel) open(cancel.dataset.continuationCancel);
        else if (cancel || event.target.closest('[data-continuation-close]')) dialog.close();
        if (event.target.closest('[data-continuation-retry]')) open(mode);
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
        const url = new URL(location.href);
        const issue = url.searchParams.get('issue');
        if (issue) {
            url.searchParams.delete('issue');
            history.replaceState(history.state, '', url);
        }
        const rowLink = issue ? root.querySelector('[data-issue-link="' + CSS.escape(issue) + '"]') : null;
        (opener ?? rowLink ?? root.querySelector('h2'))?.focus();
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
        busy = true;
        showErrors(form);
        try {
            if (!pending) {
                const fields = new FormData(form);
                appendReference?.(fields);
                appendPhotos?.(fields);
                controls();
                pending = await prepareProjectWrite(form, fields, Number(form.dataset.expected));
            }
            controls();
            const response = await sendProjectWrite(pending, 90000);
            if (response.status === pending.expected) {
                if (response.status === 201 && !(await response.json()).id) throw new Error('Missing confirmation');
                pending = null;
                busy = false;
                history.replaceState({ ...history.state, continuationSaved: true }, '', location.href);
                location.reload();
                return;
            }

            const status = response.type === 'opaqueredirect' ? 401 : response.status;
            if (!errors[status]) throw new Error('Confirmation unavailable');
            const fields = status === 422 ? (await response.json()).errors : {};
            if (!pending.uncertain) pending = null;
            showErrors(form, (pending ? 'Save still unconfirmed. ' : '') + errors[status], fields);
        } catch {
            if (pending) pending.uncertain = true;
            showErrors(form, pending
                ? 'Save unconfirmed. Check your connection and retry the original submission.'
                : 'The submission could not be prepared. Try again.');
        } finally {
            busy = false;
            controls();
        }
    });

    const initial = root.dataset.continuationInitial;
    if (initial === 'report') {
        opener = root.querySelector('[data-continuation-open="report"]');
        const url = new URL(location.href);
        url.searchParams.delete('report');
        history.replaceState(history.state, '', url);
    }
    if (initial) open(initial);
}

document.querySelectorAll('[data-continuation]').forEach(continuation);
window.addEventListener('pageshow', event => {
    if (event.persisted && document.querySelector('[data-continuation]')) location.reload();
});
