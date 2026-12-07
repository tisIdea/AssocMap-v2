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
    function updateButton() {
        button.disabled = testMode || !ready || sending || submitted;
        button.textContent = testMode ? 'Submission unavailable' : sending ? 'Submitting…' : submitted ? 'Application submitted' : 'Submit application';
        if (testMode) status.textContent = '';
        else if (!ready) status.textContent = 'Associations could not be loaded. Please reload the page and try again.';
        else if (!sending && !submitted) status.textContent = '';
    }
    window.addEventListener('assocmap-development-testing-change', event => {
        testMode = Boolean(event.detail.enabled);
        updateButton();
    });
    fetch(association.dataset.associationsUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' })
        .then(response => { if (!response.ok) throw new Error('Association list unavailable'); return response.json(); })
        .then(items => {
            association.replaceChildren(new Option('Select an association', ''));
            for (const item of items) association.add(new Option(item.name, item.id));
            ready = items.length > 0;
            associationStatus.textContent = ready ? '' : 'No associations are available for applications yet.';
            updateButton();
        })
        .catch(() => {
            association.replaceChildren(new Option('Associations unavailable', ''));
            associationStatus.textContent = 'The association list could not be loaded. Please reload and try again.';
            updateButton();
        });
    updateButton();

    button.addEventListener('click', async () => {
        if (testMode || !ready || sending || submitted) return;
        const idCheck = document.querySelector('[data-id-capture]')?.dataset.idTypeCheck;
        if (idCheck === 'mismatch' || idCheck === 'pending') {
            status.textContent = idCheck === 'pending' ? 'Please wait while we check the ID.' : 'The ID does not match the selected ID type. Return to Step 1 to update it.';
            return;
        }
        const get = selector => document.querySelector(selector)?.value.trim() || '';
        const personal = name => get(`[data-ocr-field="${name}"]`);
        const accepted = document.querySelector('[data-privacy-check]')?.checked;
        if (!association.value || !get('[data-id-type]') || !personal('first_name') || !personal('last_name') || !personal('birth_date') || !personal('sex')) {
            status.textContent = 'Select an association and ID type, and complete the required personal details before submitting.';
            return;
        }
        if (!accepted) { status.textContent = 'Please read and accept the Privacy Notice and Terms of Use before submitting.'; return; }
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
        sending = true;
        updateButton();
        try {
            const response = await fetch(button.dataset.submissionUrl, {
                method: 'POST', body,
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': get('input[name="_token"]') },
            });
            const result = await response.json();
            if (!response.ok) throw new Error(response.status === 422 ? (Object.values(result.errors || {}).flat()[0] || result.message) : 'Submission could not be completed. Please try again.');
            submitted = true;
            status.textContent = `Application submitted for review. Reference number: ${result.reference}`;
        } catch (error) {
            status.textContent = error.message || 'Submission could not be completed. Please try again.';
        } finally {
            sending = false;
            const message = status.textContent;
            updateButton();
            if (message && !testMode) status.textContent = message;
        }
    });
})();
