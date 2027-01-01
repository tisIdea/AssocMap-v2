// A successful response proves the address only for this session and workflow.
(() => {
    const panel = document.querySelector('[data-mailbox]');
    if (!panel) return;
    const form = panel.closest('form') || document;
    const email = form.querySelector('[name="email"]');
    const send = panel.querySelector('[data-mailbox-send]');
    const verify = panel.querySelector('[data-mailbox-verify]');
    const challenge = panel.querySelector('[data-mailbox-challenge]');
    const code = panel.querySelector('[data-mailbox-code]');
    const status = panel.querySelector('[data-mailbox-status]');
    const address = () => email.value.trim().toLowerCase();
    let generation = 0;
    let expiry;

    function reset(message = '') {
        generation++;
        clearTimeout(expiry);
        delete email.dataset.verified;
        challenge.hidden = true;
        send.hidden = false;
        send.textContent = 'Send verification code';
        code.value = '';
        status.textContent = message;
        window.AssocMapApplicationValidation?.validate();
    }

    async function request(check) {
        if (!email.reportValidity()) return;
        if (check && !/^[0-9]{8}$/.test(code.value.trim())) {
            status.textContent = 'Enter all eight digits from your email.';
            code.focus();
            return;
        }
        const current = generation;
        const target = address();
        send.disabled = verify.disabled = true;
        status.textContent = check ? 'Checking code…' : 'Requesting code…';
        try {
            const response = await fetch(check ? panel.dataset.verify : panel.dataset.send, {
                method: 'POST', cache: 'no-store', redirect: 'error',
                headers: {
                    Accept: 'application/json', 'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value,
                },
                body: JSON.stringify({ email: target, ...(check ? { code: code.value.trim() } : {}) }),
            });
            if (current !== generation || target !== address()) return;
            if (response.status === 429) {
                status.textContent = 'Too many requests. Wait at least a minute before trying again.';
            } else if (response.status === 403 || response.status === 419) {
                status.textContent = 'Your session expired. Restart this form to verify your email.';
            } else if (response.status !== 204) {
                status.textContent = check ? 'Invalid or expired code. Try the latest code or request a new one.' : 'Could not request a code. Check your address and try again.';
            } else if (check) {
                email.dataset.verified = target;
                challenge.hidden = send.hidden = true;
                code.value = '';
                status.textContent = 'Email verified. Continue within 30 minutes.';
                window.AssocMapApplicationValidation?.validate();
                expiry = setTimeout(() => reset('Verification expired. Request another code.'), 30 * 60 * 1000);
            } else {
                challenge.hidden = false;
                send.textContent = 'Resend code';
                status.textContent = 'Check your email. The newest code expires in 10 minutes. Wait one minute before resending.';
                code.value = '';
                code.focus();
            }
        } catch {
            if (current === generation) status.textContent = 'Could not connect. Check your connection and try again.';
        } finally {
            send.disabled = verify.disabled = false;
        }
    }

    email.addEventListener('input', () => reset());
    send.addEventListener('click', () => request(false));
    verify.addEventListener('click', () => request(true));
    code.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            verify.click();
        }
    });
    if (form !== document) form.addEventListener('submit', event => {
        if (email.dataset.verified !== address()) {
            event.preventDefault();
            status.textContent = 'Verify this address before continuing.';
            (challenge.hidden ? send : code).focus();
        }
    });
})();
