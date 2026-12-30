const intake = document.querySelector('[data-project-intake]');

if (intake) {
    setupApprovalIntake(intake);
}

function setupApprovalIntake(form) {
    const find = (selector) => form.querySelector(selector);
    const elements = (selector) => [...form.querySelectorAll(selector)];
    const field = (name) => form.elements.namedItem(name);
    const button = (action) => find('[data-action="' + action + '"]');
    const panels = elements('[data-step]');
    const labels = elements('[data-step-label]');
    const live = find('[data-live]');
    const errors = find('[data-errors]');
    const reviewUrl = form.dataset.reviewUrl;
    const admin = form.dataset.admin === 'true';
    const supplement = form.dataset.supplement;
    const projectFields = ['project_name', 'commodity', 'production_system', 'target_units',
        'project_duration', 'program_year', 'issue_date', 'reference_number', 'review_note'];
    const lineFields = ['item', 'category', 'quantity', 'unit', 'source_reference', 'review_note'];
    const sourceIndices = new WeakMap();
    let step = 0;
    let busy = false;
    let completed = false;
    let review = null;
    let reviewAssociation = null;
    let selectedYear = null;
    let selectedReview = null;
    let selectedProject = null;
    let match = null;
    let pollTimer = null;
    let sourcesFor = null;

    const associationId = () => field('association_id').value;
    const selectedUrl = () => reviewUrl + '/' + encodeURIComponent(review.id) + '/associations/' + encodeURIComponent(associationId());
    const message = (value) => {
        live.textContent = value;
        live.hidden = !value;
    };

    function openStep(next) {
        step = next;
        for (const [index, panel] of panels.entries()) {
            panel.hidden = index !== next;
            if (index === next) {
                labels[index].setAttribute('aria-current', 'step');
            } else {
                labels[index].removeAttribute('aria-current');
            }
        }
        panels[next].querySelector('h2').focus();
    }

    function humanize(value) {
        const text = String(value ?? '').replaceAll('_', ' ');
        return text.charAt(0).toUpperCase() + text.slice(1);
    }

    function textNode(tag, value) {
        const node = document.createElement(tag);
        node.textContent = value;
        return node;
    }

    function showWarnings(target, codes) {
        const descriptions = {
            runtime_unavailable: 'The PDF extraction worker could not access the required runtime.',
            extraction_timed_out: 'PDF extraction timed out.',
            processing_expired: 'The extraction attempt expired before the worker completed it.',
            select_beneficiary_manually: 'The document did not establish a unique beneficiary match.',
            review_component_relationships: 'Check which schedules belong to this beneficiary’s project.',
            missing_individual_quantity: 'The document did not establish an individual allocation quantity.',
            unsupported_document_layout: 'The document layout did not produce usable suggestions.',
        };
        target.replaceChildren(...[...new Set(codes)].map((code) => textNode('li', descriptions[code] ?? humanize(code))));
    }

    function resetErrors() {
        errors.hidden = true;
        for (const control of elements('[aria-invalid="true"]')) {
            control.removeAttribute('aria-invalid');
        }
    }

    function showError(error) {
        const statuses = {
            401: 'Your session ended. Sign in before continuing.',
            403: 'You no longer have permission to continue this action.',
            404: 'The approval document or selected association is unavailable.',
            409: 'The approval review is busy. Check its status and try again.',
            410: 'This review expired or is unavailable. Start a new approval review.',
            413: 'The upload exceeded the request limit. Select a PDF of up to 10 MiB.',
            419: 'Your session expired. Sign in again before submitting.',
            429: 'Too many requests. Wait a moment and try again.',
            503: 'Private approval storage or the review service is unavailable. Try again when it is available.',
        };
        const validation = error.data?.errors ?? {};
        const list = find('[data-error-list]');
        list.replaceChildren();
        for (const [key, messages] of Object.entries(validation)) {
            const line = /^lines\.(\d+)\.(\w+)$/.exec(key);
            const control = line ? elements('[data-line]')[Number(line[1])]?.querySelector('[data-field="' + line[2] + '"]') : field(key);
            control?.setAttribute?.('aria-invalid', 'true');
            const label = line ? 'Input ' + (Number(line[1]) + 1) + ', ' + humanize(line[2]) : humanize(key);
            list.append(textNode('li', label + ' — ' + messages.join(' ')));
        }
        find('[data-error-summary]').textContent = Object.keys(validation).length
            ? 'Review the fields below. Your entries have been kept.'
            : statuses[error.status] ?? error.userMessage ?? 'The request could not be completed. Check your connection and try again.';
        errors.hidden = false;
        errors.focus();
    }

    function requestError(status, data) {
        return { status, data };
    }

    async function request(url, payload) {
        const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': field('_token').value };
        if (payload !== undefined) {
            headers['Content-Type'] = 'application/json';
        }
        const response = await fetch(url, {
            method: payload === undefined ? 'GET' : 'POST',
            headers,
            body: payload === undefined ? undefined : JSON.stringify(payload),
            cache: 'no-store',
        });
        const data = await response.json().catch(() => null);
        if (!response.ok || !data) {
            throw requestError(response.status, data);
        }
        return data;
    }

    function upload(data) {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            const progress = find('progress');
            xhr.open('POST', reviewUrl);
            xhr.timeout = 120000;
            xhr.responseType = 'json';
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-CSRF-TOKEN', field('_token').value);
            xhr.upload.addEventListener('progress', (event) => {
                if (event.lengthComputable) {
                    progress.value = Math.floor(event.loaded * 100 / event.total);
                }
            });
            xhr.addEventListener('load', () => {
                if (xhr.status === 202 && xhr.response?.id) {
                    resolve(xhr.response);
                } else {
                    reject(requestError(xhr.status, xhr.response));
                }
            });
            xhr.addEventListener('error', () => reject(requestError(0)));
            xhr.addEventListener('timeout', () => reject({ userMessage: 'The upload timed out. Try submitting the PDF again.' }));
            xhr.send(data);
        });
    }

    async function perform(action) {
        if (busy || completed) {
            return;
        }
        busy = true;
        resetErrors();
        try {
            await action();
        } catch (error) {
            if (error.status === 410) {
                forgetReview();
                openStep(1);
            }
            showError(error);
        } finally {
            busy = false;
            updateConfirmButton();
        }
    }

    function validate(controls) {
        return controls.every((control) => control.disabled || control.reportValidity());
    }

    function forgetReview() {
        clearTimeout(pollTimer);
        review = null;
        selectedReview = null;
        selectedProject = null;
        match = null;
        find('[data-review-state]').hidden = true;
        for (const link of elements('[data-source-link]')) {
            link.hidden = true;
            link.removeAttribute('href');
        }
        for (const action of ['restart', 'poll', 'retry', 'load-review']) {
            button(action).hidden = true;
        }
        button('upload').hidden = false;
        toggleSource();
    }

    function toggleSource() {
        const existing = field('source').value === 'existing';
        find('[data-upload]').hidden = existing;
        find('[data-reuse]').hidden = !existing;
        find('.approval-source-options').disabled = Boolean(review);
        field('approval_pdf').disabled = Boolean(review);
        field('approval_document_id').disabled = Boolean(review);
    }

    async function loadSources() {
        toggleSource();
        if (field('source').value !== 'existing' || sourcesFor === associationId()) {
            return;
        }
        const select = field('approval_document_id');
        select.replaceChildren(new Option('Select a document', ''));
        const note = find('[data-source-note]');
        note.textContent = 'Loading authorized approval documents…';
        try {
            const { documents } = await request(reviewUrl + '/sources/' + encodeURIComponent(associationId()));
            select.append(...documents.map((document) => new Option(document.label, document.id)));
            note.textContent = documents.length ? '' : 'No reusable approval documents are available for this association.';
            sourcesFor = associationId();
        } catch (error) {
            note.textContent = 'Approval documents could not be loaded. Select this source again to retry.';
            throw error;
        }
    }

    function updateReview(next) {
        review = next;
        toggleSource();
        const processing = next.status === 'processing';
        const ready = next.status === 'ready';
        find('[data-review-state]').hidden = false;
        find('[data-review-message]').textContent = processing
            ? 'The approval is queued or being extracted. This page checks for results automatically.'
            : ready ? 'Extraction completed. Verify the suggestions before confirming.'
                : 'Extraction did not provide usable suggestions. Retry extraction or use an authorized manual review.';
        showWarnings(find('[data-review-warnings]'), next.warnings ?? []);
        button('restart').hidden = false;
        button('upload').hidden = true;
        button('poll').hidden = !processing;
        button('retry').hidden = processing || ready;
        button('load-review').hidden = processing || (!ready && !admin);
        for (const link of elements('[data-source-link]')) {
            link.href = reviewUrl + '/' + encodeURIComponent(next.id) + '/document';
            link.hidden = false;
        }
        clearTimeout(pollTimer);
        if (processing) {
            pollTimer = setTimeout(poll, 4000);
        }
    }

    async function poll() {
        const id = review?.id;
        if (!id) {
            return;
        }
        clearTimeout(pollTimer);
        try {
            const next = await request(reviewUrl + '/' + encodeURIComponent(id));
            if (review?.id === id) {
                updateReview(next);
            }
        } catch (error) {
            if (review?.id !== id) {
                return;
            }
            if (error.status === 410) {
                forgetReview();
            }
            showError(error);
        }
    }

    async function startReview() {
        const existing = field('source').value === 'existing';
        const data = new FormData();
        data.set('association_id', associationId());
        if (existing) {
            if (!field('approval_document_id').value) {
                throw { userMessage: 'Select an authorized approval document.' };
            }
            data.set('approval_document_id', field('approval_document_id').value);
        } else {
            const file = field('approval_pdf').files[0];
            if (!file || !/\.pdf$/i.test(file.name) || file.size > 10 * 1024 * 1024) {
                throw { userMessage: 'Select a PDF file no larger than 10 MiB.' };
            }
            data.set('approval_pdf', file);
        }
        const progress = find('[data-progress]');
        progress.hidden = existing;
        find('progress').removeAttribute('value');
        message(existing ? 'Preparing the selected approval document…' : 'Sending approval PDF…');
        try {
            const next = existing ? await request(reviewUrl, Object.fromEntries(data)) : await upload(data);
            reviewAssociation = associationId();
            updateReview(next);
        } finally {
            progress.hidden = true;
            message('');
        }
    }

    function formatEvidence(line) {
        const pages = line.source_pages?.length ? ' · p. ' + line.source_pages.join(', ') : '';
        return (line.source_allocation ?? '') + pages;
    }

    function updateEmptyLines() {
        const count = elements('[data-line]').length;
        find('[data-empty-lines]').hidden = count !== 0;
        find('.approval-allocation-head').hidden = count === 0;
        button('add-line').disabled = count >= 100;
    }

    // Mark conditional evidence fields without replacing the server's normalization and validation.
    function markLineEvidence(row, suggestion) {
        const control = key => row.querySelector('[data-field="' + key + '"]');
        const changed = suggestion.status !== 'documented'
            || ['item', 'category', 'unit'].some(key => control(key).value.trim() !== suggestion[key])
            || Number(control('quantity').value) !== Number(suggestion.quantity);
        for (const key of ['source_reference', 'review_note']) {
            control(key).closest('label').toggleAttribute('data-required', changed);
            control(key).setAttribute('aria-required', String(changed));
        }
    }

    function markProjectNote() {
        const project = selectedReview.projects?.[selectedProject] ?? {};
        const metadata = selectedReview.document ?? {};
        const changed = projectFields.some(key => {
            const value = field(key).value.trim();
            if (key === 'review_note') return false;
            if (key === 'target_units') return Number(value) !== Number(project[key]);
            if (['program_year', 'issue_date', 'reference_number'].includes(key)) return value !== String(metadata[key] ?? '');
            return value.toLowerCase() !== String(project[key] ?? '').toLowerCase();
        });
        const note = field('review_note');
        note.labels[0].toggleAttribute('data-required', changed);
        note.setAttribute('aria-required', String(changed));
    }

    function addLine(suggestion = {}, index = null) {
        const row = find('[data-line-template]').content.firstElementChild.cloneNode(true);
        sourceIndices.set(row, index);
        find('[data-lines]').append(row);
        for (const key of lineFields) {
            row.querySelector('[data-field="' + key + '"]').value = suggestion[key] ?? '';
        }
        markLineEvidence(row, suggestion);
        row.addEventListener('input', () => markLineEvidence(row, suggestion));
        row.querySelector('[data-line-label]').textContent = index === null ? 'Additional documented input' : 'Source input ' + (index + 1);
        const details = [formatEvidence(suggestion), suggestion.free_of_charge ? 'Free of charge' : '',
            suggestion.status === 'unresolved' ? humanize(suggestion.warning ?? 'Needs review') : ''].filter(Boolean);
        row.querySelector('[data-line-source]').textContent = details.join(' · ');
        row.querySelector('[data-action="remove-line"]').hidden = index !== null;
        updateEmptyLines();
    }

    function useSuggestion(index) {
        const suggestion = index === null ? {} : selectedReview.projects[index];
        const document = selectedReview.document ?? {};
        selectedProject = index;
        const unsupported = Boolean(suggestion.unsupported_commodities?.length);
        const status = find('[data-suggestion-status]');
        const text = [];
        if (suggestion.source_pages?.length) {
            text.push('Source pages ' + suggestion.source_pages.join(', ') + '.');
        }
        const missing = [...(document.missing_fields ?? []), ...(suggestion.missing_fields ?? [])];
        if (missing.length) {
            text.push('Verify missing fields: ' + missing.map(humanize).join(', ') + '.');
        }
        if (unsupported) {
            text.push('This project lists an unsupported commodity: ' + suggestion.unsupported_commodities.join(', ') + '.');
        }
        status.textContent = text.join(' ');
        status.hidden = !text.length;
        showWarnings(find('[data-selection-warnings]'), [...(selectedReview.warnings ?? []), ...(suggestion.warnings ?? [])]);
        find('[data-project-fields]').hidden = unsupported;
        button('allocations').hidden = unsupported;
        find('[data-manual]').hidden = true;
        const values = {
            ...suggestion,
            program_year: selectedYear,
            issue_date: document.issue_date,
            reference_number: document.reference_number,
            review_note: '',
        };
        for (const key of projectFields) {
            field(key).value = values[key] ?? '';
        }
        markProjectNote();
        if (suggestion.commodity && !field('commodity').value && !unsupported) {
            status.textContent += ' The extracted commodity is unavailable in the approved catalog.';
            status.hidden = false;
        }
        find('[data-lines]').replaceChildren();
        if (suggestion.lines?.length) {
            suggestion.lines.forEach(addLine);
        } else {
            addLine();
        }
    }

    async function loadReview() {
        if (!selectedReview) {
            const result = await request(selectedUrl());
            selectedReview = result.selection;
            if (!selectedReview) {
                throw { userMessage: 'Extraction is still processing. Check its status and try again.' };
            }
            const projects = selectedReview.projects ?? [];
            const matchStatus = selectedReview.association?.match_status;
            find('[data-match-status]').textContent = matchStatus
                ? 'Beneficiary match · ' + humanize(matchStatus)
                : 'The extraction did not establish project details.';
            find('[data-project-fields]').hidden = true;
            button('allocations').hidden = true;
            find('[data-suggestion-status]').hidden = true;
            find('[data-multiple]').hidden = projects.length <= 1;
            find('[data-manual]').hidden = projects.length > 0 || !admin;
            showWarnings(find('[data-selection-warnings]'), selectedReview.warnings ?? []);
            if (projects.length > 1) {
                field('suggestion').replaceChildren(new Option('Select a project', ''),
                    ...projects.map((project, index) => new Option(
                        project.project_name ?? ([project.commodity, project.production_system].filter(Boolean).join(' · ')
                            || 'Project group ' + (index + 1)), String(index))));
            } else if (projects.length === 1) {
                useSuggestion(0);
            } else if (!admin) {
                find('[data-match-status]').textContent += ' An administrator must review this source manually.';
            }
        }
        openStep(2);
    }

    function draft() {
        const details = Object.fromEntries(projectFields.map((key) => [key, field(key).value.trim()]));
        details.target_units = details.target_units.replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '');
        const lines = elements('[data-line]').map((row) => ({
            suggestion_index: sourceIndices.get(row),
            ...Object.fromEntries(lineFields.map((key) => [key, row.querySelector('[data-field="' + key + '"]').value.trim()])),
        }));
        return { ...details, project_index: selectedProject, lines };
    }

    function renderConfirm(details, destination) {
        const association = field('association_id').selectedOptions[0].textContent.trim();
        const reference = [details.reference_number, details.issue_date].filter(Boolean).join(' · ');
        const summary = [
            ['Association', association], ['Project', details.project_name],
            ['Commodity & system', details.commodity + ' · ' + details.production_system],
            ['Program year', details.program_year], ['Production units & duration', details.target_units + ' · ' + details.project_duration],
            ['Approval', reference], ['Review note', details.review_note],
        ];
        find('[data-confirm-details]').replaceChildren(...summary.filter(([, value]) => value)
            .map(([label, value]) => {
                const item = textNode('div', '');
                item.append(textNode('dt', label), textNode('dd', value));
                return item;
            }));
        find('[data-confirm-lines]').replaceChildren(...details.lines.map((line) => {
            const row = textNode('tr', '');
            const evidence = [formatEvidence(selectedReview.projects?.[selectedProject]?.lines?.[line.suggestion_index] ?? {}),
                line.source_reference, line.review_note].filter(Boolean).join(' · ');
            for (const value of [line.item, humanize(line.category), line.quantity + ' ' + line.unit, evidence]) {
                row.append(textNode('td', value || '—'));
            }
            return row;
        }));
        const project = destination.project ? destination.project.name + ' (' + destination.project.code + ')' : '';
        const labels = {
            new: 'Creates a new project with status Not Started.',
            append: 'Adds the reviewed allocations to ' + project + '. The existing project and its history are preserved.',
            suspended: project + ' is Suspended. Additional approvals cannot be recorded at this status.',
            ambiguous: 'More than one project matches. An administrator must reconcile the existing projects.',
            new_intervention: 'A prior project matched. Confirm a separately approved new intervention to create a Not Started project.',
            administrator_required: 'An administrator must confirm a separately approved new intervention.',
            wrong_target: 'The reviewed approval does not match the selected project. Check the association, commodity and production system.',
        };
        find('[data-destination]').textContent = labels[destination.state];
        field('new_intervention_confirmed').required = destination.state === 'new_intervention';
        find('[data-intervention]').hidden = destination.state !== 'new_intervention';
        find('[data-confirm-options]').hidden = !['new', 'append', 'new_intervention'].includes(destination.state);
        for (const name of ['bfar_approved', 'reviewed', 'new_intervention_confirmed']) {
            field(name).checked = false;
        }
        find('[data-confirm]').textContent = destination.state === 'append' ? 'Confirm additional provision' : 'Confirm and register';
    }

    async function showConfirmation() {
        if (!validate(elements('[data-line] input, [data-line] select'))) {
            return;
        }
        const details = draft();
        if (!details.lines.length) {
            throw { userMessage: 'Add at least one documented allocation before confirming.' };
        }
        const query = new URLSearchParams({ commodity: details.commodity, production_system: details.production_system });
        const result = await request(selectedUrl() + '/match?' + query);
        match = supplement && (result.project?.id !== supplement || result.state !== 'append')
            ? { state: 'wrong_target' } : result;
        renderConfirm(details, match);
        openStep(4);
    }

    function updateConfirmButton() {
        const allowed = ['new', 'append', 'new_intervention'].includes(match?.state);
        find('[data-confirm]').disabled = busy || completed || !allowed || !field('bfar_approved').checked || !field('reviewed').checked
            || (match?.state === 'new_intervention' && !field('new_intervention_confirmed').checked);
    }

    find('[data-project-fields]').addEventListener('input', markProjectNote);

    form.addEventListener('change', (event) => {
        if (event.target.name === 'source') {
            void perform(loadSources);
        }
        if (event.target.name === 'suggestion') {
            resetErrors();
            if (event.target.value !== '') {
                useSuggestion(Number(event.target.value));
            } else {
                find('[data-project-fields]').hidden = true;
                button('allocations').hidden = true;
            }
        }
        updateConfirmButton();
    });

    const actions = {
        beneficiary: async () => {
            if (!validate([field('association_id'), field('selected_year')])) {
                return;
            }
            if (review && reviewAssociation !== associationId()) {
                forgetReview();
                field('approval_pdf').value = '';
            }
            const year = field('selected_year').value;
            if (selectedReview && selectedYear !== year) {
                field('program_year').value = year;
                markProjectNote();
            }
            selectedYear = year;
            openStep(1);
            await loadSources();
        },
        back: () => openStep(step - 1),
        upload: startReview,
        restart: forgetReview,
        poll,
        retry: async () => updateReview(await request(reviewUrl + '/' + encodeURIComponent(review.id) + '/retry', {})),
        'load-review': loadReview,
        manual: () => useSuggestion(null),
        allocations: () => {
            if (validate(projectFields.map(field))) {
                openStep(3);
            }
        },
        'add-line': () => {
            addLine();
            elements('[data-line]').at(-1).querySelector('input').focus();
        },
        'remove-line': (target) => {
            target.closest('[data-line]').remove();
            updateEmptyLines();
            button('add-line').focus();
        },
        'confirm-step': showConfirmation,
    };

    form.addEventListener('click', (event) => {
        const target = event.target.closest('button[data-action]');
        if (target) {
            void perform(() => actions[target.dataset.action](target));
        }
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (step !== 4 || find('[data-confirm]').disabled) {
            return;
        }
        void perform(async () => {
            updateConfirmButton();
            const payload = {
                ...draft(),
                expected_project_id: match.project?.id ?? null,
                bfar_approved: field('bfar_approved').checked,
                reviewed: field('reviewed').checked,
            };
            if (match.state === 'new_intervention') {
                payload.new_intervention_confirmed = field('new_intervention_confirmed').checked;
            }
            const result = await request(selectedUrl() + '/confirm', payload);
            if (!result.url || new URL(result.url, window.location.href).origin !== window.location.origin) {
                throw { userMessage: 'The server returned an invalid project link. Check the project directory before retrying.' };
            }
            completed = true;
            window.location.assign(result.url);
        });
    });

    form.hidden = false;
}
