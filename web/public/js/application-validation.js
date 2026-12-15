// Validate the entire application before opening the submission confirmation.
(() => {
    const button = document.querySelector('[data-normal-submit]');
    const toast = document.querySelector('[data-application-toast]');
    if (!button || !toast) return;
    const selectors = [
        '[data-association]', '[data-id-type]', '[data-ocr-field="first_name"]', '[data-ocr-field="last_name"]',
        '[data-ocr-field="birth_date"]', '[data-ocr-field="sex"]', '[name="mobile"]', '[name="email"]',
        '[data-label="Municipality *"]', '[data-label="Barangay *"]', '[data-label="Sitio or street address *"]',
        '[data-livelihood]', '[data-photo]', '[data-privacy-check]', '[name="fishr"]', '[name="rsbsa"]', '[name="fishing_activity_other"]', '[data-reason]',
    ];
    const fields = selectors.map(selector => document.querySelector(selector)).filter(Boolean);
    let attempted = false;
    let timer;
    let onChange = () => {};
    function errorFor(field) {
        if (field.matches('[data-privacy-check]')) return field.checked ? '' : 'please accept the privacy notice and terms.';
        if (field.matches('[data-photo]')) return field.files.length ? '' : 'please add your 2×2 photo.';
        const value = field.value.trim();
        if (!value && field.required) return 'this field is required.';
        if (field.name === 'fishing_activity_other' && document.querySelector('[name="fishing_activity"]')?.value === 'Other' && !value) return 'please specify your activity.';
        if (!value) return '';
        if (field.name === 'mobile' && !/^09\d{9}$/.test(value)) return 'enter a valid philippine mobile number.';
        if (field.name === 'fishr' && !/^[A-Z]{3}-\d{2}-[A-Z0-9]-\d{4}-\d{6}$/.test(value)) return 'enter a valid fishr number.';
        if (field.name === 'rsbsa' && !/^(?:\d{15}|\d{2}-\d{2}-\d{2}-\d{3}-\d{6})$/.test(value)) return 'enter a valid rsbsa number.';
        if (field.matches('[data-reason]') && value.split(/\s+/u).length > 300) return 'use no more than 300 words.';
        if (field.validity && !field.validity.valid) return 'please check this field.';
        return '';
    }
    function showError(field, error) {
        field.setAttribute('aria-invalid', String(Boolean(error)));
        if (field.matches('[data-photo]')) field.closest('[data-document-row]')?.classList.toggle('application-invalid', Boolean(error));
        let message = field._applicationValidationMessage;
        if (!message && error) {
            message = document.createElement('span');
            message.className = 'mt-1 block text-xs font-normal text-red-700';
            message.id = `application-submit-error-${fields.indexOf(field)}`;
            const describedBy = (field.getAttribute('aria-describedby') || '').trim();
            field.setAttribute('aria-describedby', [describedBy, message.id].filter(Boolean).join(' '));
            if (field.matches('[data-photo]')) field.closest('[data-document-row]').append(message);
            else if (field.matches('[data-privacy-check]')) field.parentElement.append(message);
            else field.insertAdjacentElement('afterend', message);
            field._applicationValidationMessage = message;
        }
        if (message) { message.textContent = error; message.hidden = !error; }
    }
    function validate(showErrors = false) {
        if (showErrors) attempted = true;
        let first = null;
        for (const field of fields) {
            const error = errorFor(field);
            if (error && !first) first = field;
            if (attempted) showError(field, error);
        }
        const idCheck = document.querySelector('[data-id-capture]')?.dataset.idTypeCheck;
        const idPending = idCheck === 'pending' || idCheck === 'mismatch';
        const idFieldsLocked = fields.some(field => field.matches('[data-ocr-field="first_name"]') && field.disabled);
        const valid = !first && !idPending && !idFieldsLocked;
        button.setAttribute('aria-disabled', String(!valid));
        onChange(valid);
        if (showErrors && !valid) {
            toast.textContent = idPending && !first ? 'please check your id.' : 'please complete the highlighted fields.';
            toast.hidden = false;
            clearTimeout(timer);
            timer = setTimeout(() => { toast.hidden = true; }, 5000);
            const target = first || document.querySelector('[data-id-type]');
            const step = target?.closest('[data-application-step]')?.dataset.applicationStep;
            if (step && step !== '4') window.AssocMapApplicationForm?.showStep(Number(step));
            if (!target?.matches('[data-photo]')) target?.focus();
        }
        return valid;
    }
    for (const field of fields) {
        field.addEventListener('input', () => validate());
        field.addEventListener('change', () => validate());
    }
    document.querySelector('[name="fishing_activity"]')?.addEventListener('change', () => validate());
    document.querySelectorAll('[data-remove-document]').forEach(button => button.addEventListener('click', () => validate()));
    const capture = document.querySelector('[data-id-capture]');
    if (capture) new MutationObserver(() => validate()).observe(capture, { attributes: true, attributeFilter: ['data-id-type-check'] });
    window.AssocMapApplicationValidation = { validate, onChange: callback => { onChange = callback; } };
    validate();
})();
