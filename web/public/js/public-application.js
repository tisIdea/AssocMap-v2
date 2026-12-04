// Controls the membership form, review, and local test preview.
const steps = [...document.querySelectorAll('[data-application-step]')];
const idInput = document.querySelector('#applicant-id');
const idPreview = document.querySelector('[data-id-preview]');
const idStatus = document.querySelector('[data-id-status]');
const clearIdButton = document.querySelector('[data-clear-id]');
let idPreviewUrl = null;

function clearId() {
    if (idPreviewUrl) URL.revokeObjectURL(idPreviewUrl);
    idPreviewUrl = null;
    idPreview.removeAttribute('src');
    idPreview.hidden = true;
    clearIdButton.hidden = true;
    idInput.value = '';
}

idInput?.addEventListener('change', () => {
    const file = idInput.files[0];
    if (idPreviewUrl) URL.revokeObjectURL(idPreviewUrl);
    idPreviewUrl = null;
    if (!file) { clearId(); return; }
    if (!['image/jpeg', 'image/png'].includes(file.type) || file.size > 5 * 1024 * 1024) {
        clearId();
        idStatus.textContent = 'Choose a JPG or PNG image smaller than 5 MB.';
        return;
    }
    idPreviewUrl = URL.createObjectURL(file);
    idPreview.src = idPreviewUrl;
    idPreview.hidden = false;
    clearIdButton.hidden = false;
    idStatus.textContent = 'ID scanning is unavailable.';
});
clearIdButton?.addEventListener('click', () => { clearId(); idStatus.textContent = 'Image removed.'; });
window.addEventListener('pagehide', () => { if (idPreviewUrl) URL.revokeObjectURL(idPreviewUrl); });

const reason = document.querySelector('[data-reason]');
const reasonCounter = document.querySelector('#reason-counter');
function wordCount(value) { return value.trim() ? value.trim().split(/\s+/u).length : 0; }
reason?.addEventListener('input', () => {
    const words = wordCount(reason.value);
    reasonCounter.textContent = `${words} / 300 words · ${reason.value.length} / 2,000 characters`;
    reason.setCustomValidity(words > 300 ? 'Please use no more than 300 words.' : '');
});

const validationMessage = document.querySelector('[data-validation]');
const mobile = document.querySelector('[name="mobile"]');
const email = document.querySelector('[name="email"]');
const fishingActivity = document.querySelector('[data-fishing-activity]');
const otherActivityLabel = document.querySelector('[data-activity-other-label]');
const otherActivity = document.querySelector('[name="fishing_activity_other"]');
fishingActivity?.addEventListener('change', () => {
    otherActivityLabel.hidden = fishingActivity.value !== 'Other';
    if (otherActivityLabel.hidden) otherActivity.value = '';
});
const fishrInput = document.querySelector('[name="fishr"]');
const fishrError = document.querySelector('#fishr-error');
// This project uses the segmented CFR example from the 2005 draft, not a registry lookup.
function validateFishr() {
    const value = fishrInput.value.trim();
    const valid = value === '' || /^[A-Z]{3}-[0-9]{2}-[A-Z0-9]-[0-9]{4}-[0-9]{6}$/.test(value);
    fishrError.hidden = valid;
    fishrInput.setAttribute('aria-invalid', String(!valid));
    return valid;
}
fishrInput?.addEventListener('blur', validateFishr);
fishrInput?.addEventListener('input', () => {
    fishrInput.value = fishrInput.value.toUpperCase();
    validateFishr();
});
const rsbsa = document.querySelector('[name="rsbsa"]');
const rsbsaError = document.querySelector('#rsbsa-error');
function validateRsbsa() {
    const value = rsbsa.value.trim();
    const valid = value === '' || /^\d{15}$/.test(value) || /^\d{2}-\d{2}-\d{2}-\d{3}-\d{6}$/.test(value);
    rsbsaError.hidden = valid;
    rsbsa.setAttribute('aria-invalid', String(!valid));
    return valid;
}
rsbsa?.addEventListener('blur', validateRsbsa);
function formatRsbsa(value) {
    const digits = value.replace(/[^0-9]/g, '').slice(0, 15);
    const parts = [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4, 6), digits.slice(6, 9), digits.slice(9, 15)];
    return parts.filter(Boolean).join('-');
}
rsbsa?.addEventListener('input', () => {
    const selectionStart = rsbsa.selectionStart ?? rsbsa.value.length;
    const digitsBeforeCursor = rsbsa.value.slice(0, selectionStart).replace(/[^0-9]/g, '').length;
    rsbsa.value = formatRsbsa(rsbsa.value);
    const cursor = formatRsbsa(rsbsa.value.replace(/[^0-9]/g, '').slice(0, digitsBeforeCursor)).length;
    rsbsa.setSelectionRange(cursor, cursor);
    validateRsbsa();
});
rsbsa?.addEventListener('keydown', event => {
    const position = rsbsa.selectionStart;
    if (event.key !== 'Backspace' || position !== rsbsa.selectionEnd || !position || rsbsa.value[position - 1] !== '-') return;
    event.preventDefault();
    rsbsa.value = rsbsa.value.slice(0, position - 2) + rsbsa.value.slice(position);
    rsbsa.setSelectionRange(position - 2, position - 2);
    rsbsa.dispatchEvent(new Event('input', { bubbles: true }));
});

email?.addEventListener('input', () => { email.value = email.value.toLowerCase(); });

// Show immediate format feedback; successful formatting is not identity or registry verification.
function fieldFeedback(field, requireValue) {
    const value = field.value.trim();
    if (!value && requireValue) return field.dataset.liveMessage || 'This field is required.';
    if (!value) return '';
    if (field.name === 'mobile' && !/^09\d{9}$/.test(value)) return 'Enter an 11-digit Philippine mobile number starting with 09.';
    if (field.name === 'email' && field.validity.typeMismatch) return 'Enter a valid email address.';
    if (field.matches('[data-reason]') && wordCount(value) > 300) return 'Please use no more than 300 words.';
    return '';
}

const liveFields = [
    document.querySelector('[data-id-type]'), mobile, email,
    ...document.querySelectorAll('[data-application-step="2"] [data-label]'),
    document.querySelector('[data-livelihood]'), otherActivity, reason,
].filter(Boolean);
liveFields.forEach((field, index) => {
    const message = document.createElement('span');
    message.id = `application-field-error-${index}`;
    message.className = 'mt-1 block text-xs font-normal text-red-700';
    message.hidden = true;
    message.setAttribute('aria-live', 'polite');
    field.insertAdjacentElement('afterend', message);
    const describedBy = (field.getAttribute('aria-describedby') || '').trim();
    field.setAttribute('aria-describedby', [describedBy, message.id].filter(Boolean).join(' '));
    let touched = false;
    const update = force => {
        const required = field.required || (field === otherActivity && fishingActivity.value === 'Other');
        const text = fieldFeedback(field, required && force);
        message.textContent = text;
        message.hidden = !text;
        field.setAttribute('aria-invalid', String(Boolean(text)));
    };
    field.addEventListener('input', () => { if (field.value.trim() || touched) update(touched); });
    field.addEventListener('change', () => { if (field.value.trim() || touched) update(touched); });
    field.addEventListener('blur', () => { touched = true; update(true); });
});
function validateContact() {
    if (!/^09\d{9}$/.test(mobile.value.trim())) return 'Enter an 11-digit Philippine mobile number starting with 09.';
    if (email.value && !email.validity.valid) return 'Enter a valid email address.';
    for (const input of document.querySelectorAll('[data-application-step="2"] [data-label]')) {
        if (!input.value.trim()) return `Please enter your ${input.dataset.label.replace(' *', '').toLowerCase()}.`;
    }
    if (!document.querySelector('[data-livelihood]').value.trim()) return 'Please enter your fishing or livelihood background.';
    if (fishingActivity.value === 'Other' && !otherActivity.value.trim()) return 'Please specify your fishing activity.';
    if (wordCount(reason.value) > 300) return 'Your reason must be 300 words or fewer.';
    if (!validateFishr()) return 'Enter a complete CFR control number using the format shown.';
    if (!validateRsbsa()) return 'Enter a valid RSBSA reference number.';
    return '';
}

const documentError = document.querySelector('[data-document-error]');
document.querySelectorAll('[data-document-row]').forEach(row => {
    const input = row.querySelector('[data-document]');
    const filename = row.querySelector('[data-file-name]');
    const action = row.querySelector('[data-file-action]');
    const remove = row.querySelector('[data-remove-document]');
    const refresh = () => {
        const file = input.files[0];
        filename.textContent = file ? `${file.name} · ${(file.size / 1048576).toFixed(2)} MB` : 'JPG, PNG or PDF · up to 5 MB';
        action.textContent = file ? 'Replace' : 'Select file';
        remove.hidden = !file;
    };
    input.addEventListener('change', () => {
        const file = input.files[0];
        const valid = !file || (['application/pdf', 'image/jpeg', 'image/png'].includes(file.type) && file.size <= 5 * 1024 * 1024);
        documentError.hidden = valid;
        if (!valid) { documentError.textContent = 'Choose a JPG, PNG, or PDF file no larger than 5 MB.'; input.value = ''; }
        refresh();
    });
    remove.addEventListener('click', () => { input.value = ''; refresh(); });
});

// Keep progress, focus, and the visible form step in sync.
function showStep(number) {
    steps.forEach(section => { section.hidden = Number(section.dataset.applicationStep) !== number; });
    document.querySelectorAll('[data-progress]').forEach(item => {
        const active = Number(item.dataset.progress) === number;
        if (active) item.setAttribute('aria-current', 'step'); else item.removeAttribute('aria-current');
        item.classList.toggle('text-[#125db2]', active);
        item.classList.toggle('text-slate-500', !active);
        const badge = item.querySelector('span');
        badge.classList.toggle('bg-[#125db2]', active);
        badge.classList.toggle('text-white', active);
        badge.classList.toggle('bg-[#edf2fa]', !active);
        badge.classList.toggle('text-[#526679]', !active);
    });
    const heading = steps.find(section => Number(section.dataset.applicationStep) === number)?.querySelector('h2');
    heading?.focus({ preventScroll: true });
    heading?.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
}
document.querySelector('[data-progress="1"]')?.setAttribute('aria-current', 'step');

// This control only exists in the local environment and never submits application data.
let testMode = window.AssocMapTestMode?.enabled() ?? false;
function updateTestMode(enabled) {
    testMode = enabled;
    document.querySelector('[data-normal-submit]').hidden = enabled;
    document.querySelector('[data-normal-submit-message]').hidden = enabled;
    const preview = document.querySelector('[data-preview-submit]');
    if (preview) preview.hidden = !enabled;
    if (enabled) validationMessage.hidden = true;
}
updateTestMode(testMode);
window.addEventListener('assocmap-test-mode-change', event => updateTestMode(event.detail.enabled));
const testSubmitDialog = document.querySelector('#test-submit-dialog');
const testReceiptDialog = document.querySelector('#test-receipt-dialog');
document.querySelector('[data-preview-submit]')?.addEventListener('click', () => testSubmitDialog.showModal());
document.querySelector('[data-test-submit-back]')?.addEventListener('click', () => testSubmitDialog.close());
document.querySelector('[data-test-confirm]')?.addEventListener('click', () => {
    testSubmitDialog.close();
    testReceiptDialog.showModal();
});

document.querySelectorAll('[data-next-step]').forEach(button => button.addEventListener('click', () => {
    const target = Number(button.dataset.nextStep);
    if (target === 3 && !testMode) {
        const error = validateContact();
        validationMessage.hidden = !error;
        validationMessage.textContent = error;
        if (error) { validationMessage.focus(); return; }
    }
    // Build the review from the values and files currently selected.
    if (target === 4) {
        const review = document.querySelector('[data-review]');
        review.replaceChildren();
        for (const [number, title] of [[1, 'ID and personal information'], [2, 'Contact and livelihood']]) {
            const section = document.createElement('section');
            section.className = 'rounded-lg border border-slate-200 p-4';
            const heading = document.createElement('h3');
            heading.className = 'font-bold text-[#00274e]';
            heading.textContent = title;
            section.append(heading);
            for (const label of document.querySelectorAll(`[data-application-step="${number}"] label`)) {
                const field = label.querySelector('input:not([type="file"]), textarea, select');
                if (!field || !field.value || field.selectedIndex === 0) continue;
                const row = document.createElement('p');
                row.className = 'mt-2 break-words';
                const key = document.createElement('strong');
                key.textContent = `${label.firstChild.textContent.trim()}: `;
                row.append(key, document.createTextNode(field.value));
                section.append(row);
            }
            if (section.childElementCount === 1) section.append(document.createTextNode('No details entered.'));
            review.append(section);
        }
        const documents = document.createElement('section');
        documents.className = 'rounded-lg border border-slate-200 p-4';
        const heading = document.createElement('h3');
        heading.className = 'font-bold text-[#00274e]';
        heading.textContent = 'Supporting documents';
        documents.append(heading);
        const files = [...document.querySelectorAll('[data-document]')].filter(input => input.files.length);
        if (!files.length) documents.append(document.createTextNode('No documents selected.'));
        for (const input of files) {
            const row = document.createElement('p');
            row.className = 'mt-2 break-words';
            row.textContent = `${input.dataset.documentName}: ${input.files[0].name}`;
            documents.append(row);
        }
        review.append(documents);
    }
    showStep(target);
}));

const nextStepsButton = document.querySelector('[data-application-next-open]');
const nextStepsDialog = document.querySelector('#application-next-dialog');
if (nextStepsButton && nextStepsDialog) nextStepsButton.addEventListener('click', () => nextStepsDialog.showModal());


const privacyDialog = document.querySelector('#application-privacy-dialog');
const privacyCheck = document.querySelector('[data-privacy-check]');
document.querySelector('[data-privacy-open]')?.addEventListener('click', () => privacyDialog.showModal());
privacyCheck?.addEventListener('click', event => {
    if (privacyCheck.checked) { event.preventDefault(); privacyDialog.showModal(); }
});
document.querySelector('[data-privacy-accept]')?.addEventListener('click', () => { privacyCheck.checked = true; privacyDialog.close(); });
document.querySelector('[data-privacy-cancel]')?.addEventListener('click', () => privacyDialog.close());
document.querySelectorAll('[data-privacy-language]').forEach(button => button.addEventListener('click', () => {
    document.querySelectorAll('[data-privacy-language]').forEach(item => item.setAttribute('aria-pressed', String(item === button)));
    document.querySelectorAll('[data-privacy-content]').forEach(content => { content.hidden = content.dataset.privacyContent !== button.dataset.privacyLanguage; });
}));
