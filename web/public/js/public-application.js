// Controls the membership form, review, and local test preview.
const steps = [...document.querySelectorAll('[data-application-step]')];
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
email?.addEventListener('input', () => { email.value = email.value.toLowerCase(); });

// Show immediate format feedback; an authorized officer verifies the submitted details.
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
    if (!email.value.trim() || !email.validity.valid) return 'Enter a valid email address.';
    for (const input of document.querySelectorAll('[data-application-step="2"] [data-label]')) {
        if (!input.value.trim()) return `Please enter your ${input.dataset.label.replace(' *', '').toLowerCase()}.`;
    }
    if (!document.querySelector('[data-livelihood]').value.trim()) return 'Please enter your fishing or livelihood background.';
    if (fishingActivity.value === 'Other' && !otherActivity.value.trim()) return 'Please specify your fishing activity.';
    if (wordCount(reason.value) > 300) return 'Your reason must be 300 words or fewer.';
    return '';
}

const documentError = document.querySelector('[data-document-error]');
document.querySelectorAll('[data-document-row]').forEach(row => {
    const input = row.querySelector('[data-document]');
    const filename = row.querySelector('[data-file-name]');
    const action = row.querySelector('[data-file-action]');
    const remove = row.querySelector('[data-remove-document]');
    const isPhoto = input.hasAttribute('data-photo');
    const refresh = () => {
        const file = input.files[0];
        filename.textContent = file ? `${file.name} · ${(file.size / 1048576).toFixed(2)} MB` : isPhoto ? '' : 'JPG, PNG or PDF · up to 5 MB';
        filename.hidden = isPhoto && !file;
        action.textContent = file ? 'Replace' : isPhoto ? 'Select photo' : 'Select file';
        remove.hidden = !file;
    };
    input.addEventListener('change', () => {
        const file = input.files[0];
        const allowedTypes = isPhoto ? ['image/jpeg', 'image/png'] : ['application/pdf', 'image/jpeg', 'image/png'];
        const valid = !file || (allowedTypes.includes(file.type) && file.size <= 5 * 1024 * 1024);
        documentError.hidden = valid;
        if (!valid) { documentError.textContent = isPhoto ? 'Choose a JPG or PNG photo no larger than 5 MB.' : 'Choose a JPG, PNG, or PDF file no larger than 5 MB.'; input.value = ''; }
        refresh();
    });
    remove.addEventListener('click', () => { input.value = ''; refresh(); });
});

// Keep progress, focus, and the visible form step in sync.
function showStep(number) {
    steps.forEach(section => { section.hidden = Number(section.dataset.applicationStep) !== number; });
    if (number === 4) window.AssocMapApplicationValidation?.validate();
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
    const currentStep = number + 3;
    document.querySelectorAll('[data-application-help-step]').forEach(help => {
        help.hidden = Number(help.dataset.applicationHelpStep) !== currentStep;
    });
    document.querySelectorAll('[data-application-progress-segment]').forEach(segment => {
        const reached = Number(segment.dataset.applicationProgressSegment) <= currentStep;
        segment.classList.toggle('bg-[#125db2]', reached);
        segment.classList.toggle('bg-[#dce3ef]', !reached);
    });
    document.querySelectorAll('[data-application-progress-connector]').forEach(connector => {
        const complete = Number(connector.dataset.applicationProgressConnector) < currentStep;
        connector.classList.toggle('bg-[#125db2]', complete);
        connector.classList.toggle('bg-[#c3c6d0]', !complete);
    });
    const heading = steps.find(section => Number(section.dataset.applicationStep) === number)?.querySelector('h2');
    heading?.focus({ preventScroll: true });
    heading?.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
}
document.querySelector('[data-progress="1"]')?.setAttribute('aria-current', 'step');
window.AssocMapApplicationForm = { showStep };

// Leaving the form discards information and files held only in this page.
document.querySelectorAll('[data-change-association]').forEach(link => {
    link.addEventListener('click', event => {
        const entered = document.querySelectorAll('[data-application-step] input, [data-application-step] select, [data-application-step] textarea');
        const hasChanges = [...entered].some(field => {
            if (field.type === 'file') return field.files.length > 0;
            if (field.type === 'checkbox' || field.type === 'radio') return field.checked;
            return !field.readOnly && field.value.trim() !== '';
        });
        if (hasChanges && !window.confirm('Leave this form? Your entered details and selected files will be discarded.')) event.preventDefault();
    });
});

const validId = document.querySelector('[data-id-type]');
const idInstructions = document.querySelector('[data-valid-id-instructions]');
function describeIdImage() {
    const selection = validId.selectedOptions[0];
    const instructions = selection?.dataset.imageInstructions;
    idInstructions.hidden = !instructions;
    idInstructions.textContent = instructions ? `Add the ${instructions}. Use a clear JPG or PNG up to 5 MB, or take a photo with your camera.` : '';
    const summary = document.querySelector('[data-id-document-summary]');
    if (summary) summary.textContent = selection?.dataset.requiresBack === 'true'
        ? 'Both ID photos from Step 4 will be included automatically. Return to Step 4 to replace either photo.'
        : 'Your ID image from Step 4 will be included automatically. Return to Step 4 to replace it.';
}
validId.addEventListener('change', describeIdImage);
describeIdImage();

const suffixSelect = document.querySelector('[data-ocr-field="suffix"]');
const customSuffix = document.querySelector('[name="suffix_other"]');
const birthDate = document.querySelector('[data-ocr-field="birth_date"]');
const ageMessage = document.querySelector('#application-age');
const manilaDate = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit',
});

function updateCustomSuffix() {
    const show = suffixSelect.value === 'other';
    document.querySelector('[data-suffix-other-label]').hidden = !show;
    customSuffix.required = show;
    customSuffix.disabled = !show || suffixSelect.disabled;
}

function getAge(birth, today) {
    const [year, month, day] = birth.split('-').map(Number);
    const date = Object.fromEntries(manilaDate.formatToParts(today).map(part => [part.type, Number(part.value)]));
    const birthdayPending = month > date.month || (month === date.month && day > date.day);
    return date.year - year - Number(birthdayPending);
}

function updateBirthDate() {
    const minimumAge = Number(birthDate.dataset.minimumAge);
    const requirement = `You must be at least ${minimumAge} to apply.`;
    const age = birthDate.value ? getAge(birthDate.value, new Date()) : null;
    const error = age !== null && age < 0 ? 'Your birth date cannot be in the future.'
        : age !== null && age < minimumAge ? requirement : '';
    birthDate.setCustomValidity(error);
    ageMessage.textContent = age === null ? requirement : age < 0 ? error
        : `Age: ${age} years.${error ? ` ${error}` : ''}`;
}

suffixSelect.addEventListener('change', updateCustomSuffix);
birthDate.addEventListener('input', updateBirthDate);
birthDate.addEventListener('change', updateBirthDate);

// Connect this page to the shared switch: read its initial value and listen for changes.
// Only a rendered local control can enable development testing.
const developmentControl = document.querySelector('[data-development-test-mode]');
let testMode = Boolean(developmentControl && window.AssocMapDevelopmentTesting?.enabled());
let frontScanComplete = false;
const idFields = [...document.querySelectorAll('[data-ocr-field]')];
function updateIdFields() {
    const unlocked = testMode || frontScanComplete;
    idFields.forEach(field => { field.disabled = !unlocked; });
    updateCustomSuffix();
    updateBirthDate();
    window.AssocMapApplicationValidation?.validate();
}
window.addEventListener('id-capture-clear', event => {
    if (event.detail.side === 'front') { frontScanComplete = false; updateIdFields(); }
});
window.addEventListener('id-front-scan-complete', () => { frontScanComplete = true; updateIdFields(); });
// Test mode exposes a simulated submission and lets testers pass the contact step.
function updateTestMode(enabled) {
    testMode = enabled;
    updateIdFields();
    document.querySelector('[data-normal-submit]').hidden = enabled;
    document.querySelector('[data-normal-submit-message]').hidden = enabled;
    const preview = document.querySelector('[data-preview-submit]');
    if (preview) { preview.hidden = !enabled; preview.disabled = !enabled; }
    const requiredNote = document.querySelector('[data-required-submit-note]');
    if (requiredNote) requiredNote.hidden = enabled;
    if (enabled) validationMessage.hidden = true;
}
updateTestMode(testMode);
if (developmentControl) {
    window.addEventListener('assocmap-development-testing-change', event => updateTestMode(event.detail.enabled));
}
// These dialogs show the submission flow without sending application data.
const testSubmitDialog = document.querySelector('#test-submit-dialog');
const testReceiptDialog = document.querySelector('#test-receipt-dialog');
document.querySelector('[data-preview-submit]')?.addEventListener('click', () => {
    if (testMode) testSubmitDialog.showModal();
});
document.querySelector('[data-test-submit-back]')?.addEventListener('click', () => testSubmitDialog.close());
document.querySelector('[data-test-confirm]')?.addEventListener('click', () => {
    if (!testMode) return;
    const error = document.querySelector('[data-test-preview-error]');
    try {
        const preview = window.AssocMapDevelopmentApplicationPreview.create();
        window.AssocMapApplicationReceipt.populate('test-', preview.application);
        error.textContent = '';
        testSubmitDialog.close();
        testReceiptDialog.showModal();
    } catch (_) {
        error.textContent = 'Unable to prepare the preview. Check that browser session storage is available and try again.';
    }
});
document.querySelector('[data-test-copy-receipt]')?.addEventListener('click', async () => {
    const tracking = document.querySelector('[data-test-receipt-tracking]').textContent;
    const message = document.querySelector('[data-test-copy-message]');
    try { await navigator.clipboard.writeText(`Tracking number: ${tracking}`); message.textContent = 'Copied.'; }
    catch (_) { message.textContent = 'Could not copy. Please write down your tracking number.'; }
});

function buildApplicationReview() {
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
            if (!field || field.disabled || !field.value || field.selectedIndex === 0 || field === customSuffix) continue;
            const row = document.createElement('p');
            row.className = 'mt-2 break-words';
            const key = document.createElement('strong');
            key.textContent = `${label.firstChild.textContent.trim()}: `;
            const value = field === suffixSelect && field.value === 'other'
                ? customSuffix.value.trim()
                : field.selectedOptions?.[0]?.textContent ?? field.value;
            row.append(key, document.createTextNode(value));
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
    const selectedId = validId.selectedOptions[0];
    for (const side of ['front', 'back']) {
        if (!window.AssocMapIdCapture?.image(side)) continue;
        const row = document.createElement('p');
        const sideLabel = selectedId?.dataset.requiresBack === 'true' ? ` (${side})` : '';
        row.textContent = `Valid ID: ${selectedId?.textContent}${sideLabel}`;
        documents.append(row);
    }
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

function validateIdentity() {
    if (!validId.value) return 'Select a valid ID before continuing.';
    const missing = window.AssocMapIdCapture?.missingRequiredSide();
    if (missing === 'front') return 'Add the required image of your valid ID before continuing.';
    if (missing === 'back') return 'Add a photo of the back of your ID before continuing.';
    const check = document.querySelector('[data-id-capture]')?.dataset.idTypeCheck;
    if (check === 'pending') return 'Please wait while we read your ID image.';
    if (check === 'mismatch') return 'The image does not match the selected ID. Choose the matching ID type or add a different image.';
    if (!frontScanComplete) return 'Add the required image of your valid ID before continuing.';
    updateBirthDate();
    if (birthDate.value && !birthDate.validity.valid) return birthDate.validationMessage;
    if (customSuffix.required && !customSuffix.value.trim()) return 'Enter your suffix before continuing.';
    for (const field of idFields) {
        if (field.required && !field.value.trim()) return 'Enter your first name, last name, birth date, and sex before continuing.';
        if (!field.validity.valid) return 'Check your personal details before continuing.';
    }
    return '';
}

document.querySelectorAll('[data-next-step]').forEach(button => button.addEventListener('click', () => {
    const current = Number(button.closest('[data-application-step]').dataset.applicationStep);
    const target = Number(button.dataset.nextStep);
    // Back always returns to the earlier step so the applicant can correct a field.
    if (target < current) {
        showStep(target);
        return;
    }
    if (target === 2 && !testMode) {
        const message = validateIdentity();
        const error = document.querySelector('[data-id-type-error]');
        error.textContent = message;
        error.hidden = !message;
        if (message) { error.focus(); return; }
    }
    if (target === 3 && !testMode) {
        const error = validateContact();
        validationMessage.hidden = !error;
        validationMessage.textContent = error;
        if (error) { validationMessage.focus(); return; }
    }
    // Build the review from the values and files currently selected.
    if (target === 4) {
        const photo = document.querySelector('[data-photo]');
        if (!testMode && !photo?.files.length) {
            documentError.textContent = 'Please upload your 2×2 ID photo.';
            documentError.hidden = false;
            photo?.focus();
            return;
        }
        const residency = document.querySelector('[data-residency]');
        if (!testMode && !residency?.files.length) {
            documentError.textContent = 'Please upload your residency certificate or barangay clearance.';
            documentError.hidden = false;
            residency?.focus();
            return;
        }
        documentError.hidden = true;
        buildApplicationReview();
    }
    showStep(target);
}));

const privacyDialog = document.querySelector('#application-privacy-dialog');
const privacyCheck = document.querySelector('[data-privacy-check]');
document.querySelector('[data-privacy-open]')?.addEventListener('click', () => privacyDialog.showModal());
privacyCheck?.addEventListener('click', event => {
    if (privacyCheck.checked) { event.preventDefault(); privacyDialog.showModal(); }
});
document.querySelector('[data-privacy-accept]')?.addEventListener('click', () => { privacyCheck.checked = true; privacyCheck.dispatchEvent(new Event('change', { bubbles: true })); privacyDialog.close(); });
document.querySelector('[data-privacy-cancel]')?.addEventListener('click', () => privacyDialog.close());
document.querySelectorAll('[data-privacy-language]').forEach(button => button.addEventListener('click', () => {
    document.querySelectorAll('[data-privacy-language]').forEach(item => item.setAttribute('aria-pressed', String(item === button)));
    document.querySelectorAll('[data-privacy-content]').forEach(content => { content.hidden = content.dataset.privacyContent !== button.dataset.privacyLanguage; });
}));
