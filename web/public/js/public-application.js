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
rsbsa?.addEventListener('input', () => { if (rsbsa.getAttribute('aria-invalid') === 'true') validateRsbsa(); });

email?.addEventListener('input', () => { email.value = email.value.toLowerCase(); });
function validateContact() {
    if (mobile.value && !/^09\d{9}$/.test(mobile.value)) return 'Enter an 11-digit Philippine mobile number starting with 09.';
    if (email.value && !email.validity.valid) return 'Enter a valid email address.';
    if (wordCount(reason.value) > 300) return 'Your reason must be 300 words or fewer.';
    const fishr = document.querySelector('[name="fishr"]').value.trim();
    if (fishr && !/^[\p{L}\p{N} ./-]+$/u.test(fishr)) return 'FishR number contains unsupported characters.';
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

document.querySelectorAll('[data-next-step]').forEach(button => button.addEventListener('click', () => {
    const target = Number(button.dataset.nextStep);
    if (target === 3) {
        const error = validateContact();
        validationMessage.hidden = !error;
        validationMessage.textContent = error;
        if (error) { validationMessage.focus(); return; }
    }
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
