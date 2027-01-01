// Validate the entire application before opening the submission confirmation.
(() => {
    const button = document.querySelector('[data-normal-submit]');
    const toast = document.querySelector('[data-application-toast]');
    if (!button || !toast) return;
    const selectors = [
        '[data-association]', '[data-id-type]', '[data-ocr-field="first_name"]', '[data-ocr-field="last_name"]',
        '[data-ocr-field="suffix"]', '[data-ocr-field="birth_date"]', '[data-ocr-field="sex"]', '[name="mobile"]', '[name="email"]',
        '[data-label="Municipality *"]', '[data-label="Barangay *"]', '[data-label="Sitio or street address *"]',
        '[data-livelihood]', '[data-photo]', '[data-residency]', '[data-privacy-check]', '[name="fishing_activity_other"]', '[data-reason]',
    ];
    const fields = selectors.map(selector => document.querySelector(selector)).filter(Boolean);
    let attempted = false;
    let timer;
    let onChange = () => {};
    const fieldRules = new Map([
        ['mobile', {pattern: /^09\d{9}$/, error: 'enter a valid philippine mobile number.'}],
    ]);
    function missingValueError(field) {
        if (field.required) return 'this field is required.';
        if (field.name !== 'fishing_activity_other') return '';
        return document.querySelector('[name="fishing_activity"]')?.value === 'Other' ? 'please specify your activity.' : '';
    }
    function errorFor(field) {
        if (field.matches('[data-privacy-check]')) return field.checked ? '' : 'please accept the privacy notice and terms.';
        if (field.matches('[data-photo]')) return field.files.length ? '' : 'please add your 2×2 photo.';
        if (field.matches('[data-residency]')) return field.files.length ? '' : 'please add your residency certificate or barangay clearance.';
        const value = field.value.trim();
        return value ? formatError(field, value) : missingValueError(field);
    }
    function formatError(field, value) {
        if (field.name === 'email' && document.querySelector('[data-mailbox]') && field.dataset.verified !== value.toLowerCase()) {
            return 'Verify your email address before submitting.';
        }
        const rule = fieldRules.get(field.name);
        if (rule && !rule.pattern.test(value)) return rule.error;
        if (field.matches('[data-reason]') && value.split(/\s+/u).length > 300) return 'use no more than 300 words.';
        if (field.validity && !field.validity.valid) {
            return field.matches('[data-ocr-field="birth_date"]') && field.validity.rangeOverflow
                ? 'You must be at least 18 on the day you apply (Philippine time).'
                : 'please check this field.';
        }
        return '';
    }
    function createMessage(field) {
        const message = document.createElement('span');
        message.className = 'mt-1 block text-xs font-normal text-red-700';
        message.id = `application-submit-error-${fields.indexOf(field)}`;
        const describedBy = (field.getAttribute('aria-describedby') || '').trim();
        field.setAttribute('aria-describedby', [describedBy, message.id].filter(Boolean).join(' '));
        if (field.matches('[data-photo]')) field.closest('[data-document-row]').append(message);
        else if (field.matches('[data-privacy-check]')) field.parentElement.append(message);
        else field.insertAdjacentElement('afterend', message);
        return message;
    }
    function showError(field, error) {
        field.setAttribute('aria-invalid', String(Boolean(error)));
        if (field.matches('[data-photo]')) field.closest('[data-document-row]')?.classList.toggle('application-invalid', Boolean(error));
        let message = field._applicationValidationMessage;
        if (!message && error) {
            message = createMessage(field);
            field._applicationValidationMessage = message;
        }
        if (message) { message.textContent = error; message.hidden = !error; }
    }
    function reportInvalid(first, idPending) {
        toast.textContent = idPending && !first ? 'please check your id.' : 'please complete the highlighted fields.';
        toast.hidden = false;
        clearTimeout(timer);
        timer = setTimeout(() => { toast.hidden = true; }, 5000);
        focusInvalidField(first || document.querySelector('[data-id-type]'));
    }
    function focusInvalidField(target) {
        if (!target) return;
        const step = target.closest('[data-application-step]')?.dataset.applicationStep;
        if (step && step !== '4') window.AssocMapApplicationForm?.showStep(Number(step));
        if (!target.matches('[data-photo]')) target.focus();
    }
    function validateFields() {
        let first = null;
        for (const field of fields) {
            const error = errorFor(field);
            if (error && !first) first = field;
            if (attempted) showError(field, error);
        }
        return first;
    }
    function isIdPending() {
        const state = document.querySelector('[data-id-capture]')?.dataset.idTypeCheck;
        return state === 'pending' || state === 'mismatch';
    }
    function areIdFieldsLocked() {
        return fields.some(field => field.matches('[data-ocr-field="first_name"]') && field.disabled);
    }
    function validate(showErrors = false) {
        if (showErrors) attempted = true;
        const first = validateFields();
        const idPending = isIdPending();
        const valid = !first && !idPending && !areIdFieldsLocked();
        button.setAttribute('aria-disabled', String(!valid));
        onChange(valid);
        if (showErrors && !valid) {
            reportInvalid(first, idPending);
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
