// Submit only confirmed form details and supporting documents; ID images stay in memory.
(() => {
    const association = document.querySelector('[data-association]');
    const button = document.querySelector('[data-normal-submit]');
    const status = document.querySelector('[data-normal-submit-message]');
    const associationStatus = document.querySelector('[data-association-status]');
    if (!association || !button || !status || !associationStatus) return;

    const control = document.querySelector('[data-development-test-mode]');
    let testMode = Boolean(control && window.AssocMapDevelopmentTesting?.enabled());
    let ready = false;
    let sending = false;
    let submitted = false;
    const confirmDialog = document.querySelector('#submission-confirm-dialog');
    const receiptDialog = document.querySelector('#submission-receipt-dialog');
    document.querySelector('[data-copy-receipt]')?.addEventListener('click', async () => {
        const feedback = document.querySelector('[data-copy-receipt-message]');
        const tracking = document.querySelector('[data-receipt-tracking]').textContent;
        try {
            await navigator.clipboard.writeText(`Tracking number: ${tracking}`);
            feedback.textContent = 'Copied.';
        } catch {
            feedback.textContent = 'Could not copy. Please write down your tracking number.';
        }
    });
    document.querySelector('[data-confirm-back]')?.addEventListener('click', () => confirmDialog.close());
    document.querySelector('[data-confirm-submission]')?.addEventListener('click', () => {
        confirmDialog.close();
        return submitApplication();
    });
    let associationRequest = 0;
    function canSubmit() {
        return !testMode && ready && !sending && !submitted;
    }

    function buttonLabel() {
        if (testMode) return 'Submission unavailable';
        if (sending) return 'Submitting?';
        if (submitted) return 'Application submitted';
        return 'Submit application';
    }

    function updateButton(valid = window.AssocMapApplicationValidation.validate()) {
        button.disabled = !canSubmit() || !valid;
        button.textContent = buttonLabel();
        if (testMode) status.textContent = '';
        else if (!ready) status.textContent = 'Associations could not be loaded. Please reload the page and try again.';
        else if (!sending && !submitted) status.textContent = '';
    }
    window.AssocMapApplicationValidation.onChange(updateButton);
    window.addEventListener('assocmap-development-testing-change', event => {
        testMode = Boolean(event.detail.enabled);
        updateButton();
        loadAssociations();
    });
    function loadAssociations() {
        const request = ++associationRequest;
        ready = false;
        updateButton();
        fetch(association.dataset.associationsUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' })
        .then(response => { if (!response.ok) throw new Error('Association list unavailable'); return response.json(); })
        .then(items => {
            if (request !== associationRequest) return;
            association.replaceChildren(new Option('Select an association', ''));
            for (const item of items) association.add(new Option(item.name, item.id));
            ready = items.length > 0;
            associationStatus.textContent = ready ? '' : 'No associations are available for applications yet.';
            updateButton();
        })
        .catch(() => {
            if (request !== associationRequest) return;
            association.replaceChildren(new Option('Associations unavailable', ''));
            associationStatus.textContent = 'The association list could not be loaded. Please reload and try again.';
            updateButton();
        });
    }
    loadAssociations();
    updateButton();

    button.addEventListener('click', () => {
        if (canSubmit() && window.AssocMapApplicationValidation.validate(true)) confirmDialog.showModal();
    });
    const get = selector => document.querySelector(selector)?.value.trim() || '';
    const personal = name => get(`[data-ocr-field="${name}"]`);
    function applicationFormData() {
        const body = new FormData();
        const values = {
            association_id: association.value,
            id_type: get('[data-id-type]'),
            first_name: personal('first_name'), middle_name: personal('middle_name'),
            last_name: personal('last_name'), suffix: personal('suffix'),
            birth_date: personal('birth_date'), sex: personal('sex'),
            mobile: get('[name="mobile"]'), email: get('[name="email"]'),
            municipality: get('[data-label="Municipality *"]'), barangay: get('[data-label="Barangay *"]'),
            address: get('[data-label="Sitio or street address *"]'),
            fishr: get('[name="fishr"]'), rsbsa: get('[name="rsbsa"]'),
            fishing_activity: get('[name="fishing_activity"]'), fishing_activity_other: get('[name="fishing_activity_other"]'),
            livelihood: get('[data-livelihood]'), reason: get('[data-reason]'), privacy_accepted: '1',
        };
        for (const [key, value] of Object.entries(values)) body.append(key, value);
        for (const input of document.querySelectorAll('[data-document]')) {
            if (input.files[0]) { body.append('documents[]', input.files[0]); body.append('document_types[]', input.dataset.documentName); }
        }
        return body;
    }
    const idErrors = new Map([
        ['pending', 'Please wait while we check the ID.'],
        ['mismatch', 'The ID does not match the selected ID type. Return to Step 1 to update it.'],
    ]);

    function submissionError() {
        const idCheck = document.querySelector('[data-id-capture]')?.dataset.idTypeCheck;
        const idError = idErrors.get(idCheck);
        if (idError) return idError;

        const accepted = document.querySelector('[data-privacy-check]')?.checked;
        const hasSelection = association.value && get('[data-id-type]');
        if (!hasSelection || !['first_name', 'last_name', 'birth_date', 'sex'].every(personal)) {
            return 'Select an association and ID type, and complete the required personal details before submitting.';
        }
        return accepted ? '' : 'Please read and accept the Privacy Notice and Terms of Use before submitting.';
    }

    function responseError(status, result) {
        if (status === 422) return Object.values(result.errors || {}).flat()[0] || result.message;
        return 'Submission could not be completed. Please try again.';
    }

    async function sendApplication(body) {
        const response = await fetch(button.dataset.submissionUrl, {
            method: 'POST', body,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': get('input[name="_token"]') },
        });
        const result = await response.json();
        if (!response.ok) throw new Error(responseError(response.status, result));
        return result;
    }

    async function submitApplication() {
        if (!canSubmit() || !window.AssocMapApplicationValidation.validate(true)) return;
        const error = submissionError();
        if (error) {
            status.textContent = error;
            return;
        }
        const body = applicationFormData();
        sending = true;
        updateButton();
        try {
            const result = await sendApplication(body);
            submitted = true;
            status.textContent = 'Application submitted for review.';
            window.AssocMapApplicationReceipt.populate('', result);
            receiptDialog.showModal();
        } catch (error) {
            status.textContent = error.message || 'Submission could not be completed. Please try again.';
        } finally {
            sending = false;
            const message = status.textContent;
            updateButton();
            if (message && !testMode) status.textContent = message;
        }
    }
})();
