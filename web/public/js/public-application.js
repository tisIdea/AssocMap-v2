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

const contactFeedback = new Map([
    ['mobile', (_, value) => /^09\d{9}$/.test(value) ? '' : 'Enter an 11-digit Philippine mobile number starting with 09.'],
    ['email', field => field.validity.typeMismatch ? 'Enter a valid email address.' : ''],
]);

// Show immediate format feedback; successful formatting is not identity or registry verification.
function fieldFeedback(field, requireValue) {
    const value = field.value.trim();
    if (!value) return requireValue ? (field.dataset.liveMessage || 'This field is required.') : '';
    const error = contactFeedback.get(field.name)?.(field, value);
    if (error) return error;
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
const validateContactDetails = () => {
    for (const input of document.querySelectorAll('[data-application-step="2"] [data-label]')) {
        if (!input.value.trim()) return `Please enter your ${input.dataset.label.replace(' *', '').toLowerCase()}.`;
    }
    if (!document.querySelector('[data-livelihood]').value.trim()) return 'Please enter your fishing or livelihood background.';
    if (fishingActivity.value === 'Other' && !otherActivity.value.trim()) return 'Please specify your fishing activity.';
    return '';
};
function validateContact() {
    if (!/^09\d{9}$/.test(mobile.value.trim())) return 'Enter an 11-digit Philippine mobile number starting with 09.';
    if (!email.value.trim() || !email.validity.valid) return 'Enter a valid email address.';
    if (document.querySelector('[data-mailbox]') && email.dataset.verified !== email.value.trim().toLowerCase()) {
        return 'Verify your email address before continuing.';
    }
    const missingDetails = validateContactDetails();
    if (missingDetails) return missingDetails;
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
        const reached = Number(connector.dataset.applicationProgressConnector) < currentStep;
        connector.classList.toggle('bg-[#125db2]', reached);
        connector.classList.toggle('bg-[#c3c6d0]', !reached);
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
    const instructions = validId.selectedOptions[0]?.dataset.imageInstructions;
    idInstructions.hidden = !instructions;
    idInstructions.textContent = instructions ? `Upload the ${instructions}. Use a clear JPG or PNG up to 5 MB.` : '';
    const summary = document.querySelector('[data-id-document-summary]');
    if (summary) summary.textContent = instructions
        ? `${validId.selectedOptions[0].textContent} — front image required. The image from Step 4 will be included automatically. Return to Step 4 to replace it.`
        : 'Your ID image from Step 4 will be included automatically. Return to Step 4 to replace it.';
}
validId.addEventListener('change', describeIdImage);
describeIdImage();

// Connect this page to the shared switch: read its initial value and listen for changes.
// Only a rendered local control can enable development testing.
const developmentControl = document.querySelector('[data-development-test-mode]');
let testMode = Boolean(developmentControl && window.AssocMapDevelopmentTesting?.enabled());
let frontScanComplete = false;
const idFields = [...document.querySelectorAll('[data-ocr-field]')];
const suffixChoice = document.querySelector('#suffix-choice');
const suffixText = document.querySelector('[data-ocr-field="suffix"]');
function displaySuffix() {
    const other = suffixChoice.value === 'Other';
    document.querySelector('[data-other-suffix]').hidden = !other;
    suffixText.required = other;
}
suffixChoice?.addEventListener('change', () => {
    displaySuffix();
    suffixText.value = suffixText.required ? '' : suffixChoice.value;
    suffixText.dispatchEvent(new Event('input', { bubbles: true }));
    if (suffixText.required) suffixText.focus();
});
function updateIdFields() {
    const unlocked = testMode || frontScanComplete;
    idFields.forEach(field => { field.disabled = !unlocked; });
    if (suffixChoice) {
        suffixChoice.disabled = !unlocked;
        const standard = [...suffixChoice.options].some(option => option.value === suffixText.value);
        suffixChoice.value = standard ? suffixText.value : 'Other';
        displaySuffix();
    }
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
        error.textContent = 'Unable to prepare the simulated receipt. Try again.';
    }
});
document.querySelector('[data-test-copy-receipt]')?.addEventListener('click', async () => {
    const tracking = document.querySelector('[data-test-receipt-tracking]').textContent;
    const message = document.querySelector('[data-test-copy-message]');
    try { await navigator.clipboard.writeText(`Tracking number: ${tracking}`); message.textContent = 'Copied.'; }
    catch (_) { message.textContent = 'Could not copy. Please write down your tracking number.'; }
});

const createReviewSection = title => {
    const section = document.createElement('section');
    section.className = 'rounded-lg border border-slate-200 p-4';
    const heading = document.createElement('h3');
    heading.className = 'font-bold text-[#00274e]';
    heading.textContent = title;
    section.append(heading);
    return section;
};

const reviewPersonalDetails = (number, title) => {
    const section = createReviewSection(title);
    for (const label of document.querySelectorAll(`[data-application-step="${number}"] label`)) {
        const field = label.querySelector('input:not([type="file"]), textarea, select');
        if (!field?.value || field.selectedIndex === 0) continue;
        const row = document.createElement('p');
        row.className = 'mt-2 break-words';
        const key = document.createElement('strong');
        key.textContent = `${label.firstChild.textContent.trim()}: `;
        row.append(key, document.createTextNode(field.value));
        section.append(row);
    }
    if (section.childElementCount === 1) section.append(document.createTextNode('No details entered.'));
    return section;
};

function buildApplicationReview() {
    const review = document.querySelector('[data-review]');
    review.replaceChildren();
    review.append(reviewPersonalDetails(1, 'ID and personal information'));
    review.append(reviewPersonalDetails(2, 'Contact and livelihood'));

    const documents = createReviewSection('Supporting documents');
    const idImage = window.AssocMapIdCapture?.image('front');
    if (idImage) {
        const sideLabel = window.AssocMapIdCapture.image('back') ? 'front and optional back' : 'front';
        const row = document.createElement('p');
        row.textContent = `Valid ID: ${document.querySelector('[data-id-type]')?.selectedOptions?.[0]?.textContent} (${sideLabel})`;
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

const reportIdError = (error, text) => {
    error.textContent = text;
    error.hidden = false;
    error.focus();
    return false;
};

const pendingIdErrors = new Map([
    ['pending', 'Please wait while we check the ID.'],
    ['mismatch', 'The ID does not match the selected ID type. Change your selection or upload a different ID.'],
]);

const validateIdStep = () => {
    if (!testMode && !validId.value) {
        return reportIdError(document.querySelector('[data-id-type-error]'), 'Select a valid ID before continuing.');
    }
    if (!testMode && !frontScanComplete) {
        return reportIdError(document.querySelector('[data-id-type-error]'), 'Scan the front of your ID before continuing. If scanning fails, try a clearer image.');
    }
    const invalid = !testMode && idFields.find(field => !field.validity.valid || (field.required && !field.value.trim()));
    if (invalid) {
        const message = invalid.validity.rangeOverflow
            ? 'You must be at least 18 on the day you apply (Philippine time).'
            : 'Complete the required personal details using valid values.';
        return reportIdError(document.querySelector('[data-id-type-error]'), message);
    }
    const check = document.querySelector('[data-id-capture]')?.dataset.idTypeCheck;
    const error = document.querySelector('[data-id-type-error]');
    if (!error) return true;
    const message = pendingIdErrors.get(check);
    if (!testMode && message) return reportIdError(error, message);
    error.hidden = true;
    return true;
};

const validateContactStep = () => {
    if (testMode) return true;
    const error = validateContact();
    validationMessage.hidden = !error;
    validationMessage.textContent = error;
    if (error) validationMessage.focus();
    return !error;
};

const prepareReview = () => {
    if (!testMode && window.AssocMapIdCapture?.isReading?.()) {
        return reportIdError(documentError, 'Wait for ID processing to finish before reviewing your application.');
    }
    const photo = document.querySelector('[data-photo]');
    if (!testMode && !photo?.files.length) {
        documentError.textContent = 'Please upload your 2?2 ID photo.';
        documentError.hidden = false;
        photo?.focus();
        return false;
    }
    const residency = document.querySelector('[data-residency]');
    if (!testMode && !residency?.files.length) {
        documentError.textContent = 'Upload a residency certificate or barangay clearance.';
        documentError.hidden = false;
        residency?.focus();
        return false;
    }
    documentError.hidden = true;
    buildApplicationReview();
    return true;
};

const nextStepChecks = new Map([[2, validateIdStep], [3, validateContactStep], [4, prepareReview]]);
document.querySelectorAll('[data-next-step]').forEach(button => button.addEventListener('click', () => {
    const current = Number(button.closest('[data-application-step]').dataset.applicationStep);
    const target = Number(button.dataset.nextStep);
    if (target < current) {
        showStep(target);
        return;
    }
    const check = nextStepChecks.get(target);
    if (!check || check()) showStep(target);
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
