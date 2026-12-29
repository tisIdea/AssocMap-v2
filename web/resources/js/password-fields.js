const encoder = new TextEncoder();

document.querySelectorAll('[data-password-fields]').forEach(group => {
    const password = group.querySelector('[name="password"]');
    const confirm = group.querySelector('[name="password_confirmation"]');
    const meter = group.querySelector('progress');
    const error = group.querySelector('[data-password-error]');
    const match = group.querySelector('[data-password-match]');
    const rules = group.querySelectorAll('[data-rule]');

    group.querySelectorAll('button[aria-controls]').forEach(button => {
        const input = document.getElementById(button.getAttribute('aria-controls'));
        const label = input.labels[0].textContent.toLowerCase();
        button.hidden = false;
        button.addEventListener('click', () => {
            const visible = input.type === 'password';
            input.type = visible ? 'text' : 'password';
            button.setAttribute('aria-label', (visible ? 'Hide ' : 'Show ') + label);
            button.classList.toggle('is-visible', visible);
        });
    });

    function update() {
        const value = password.value;
        const checks = {
            length: Array.from(value).length >= password.minLength,
            lower: /\p{Ll}/u.test(value),
            upper: /\p{Lu}/u.test(value),
            number: /\p{Nd}/u.test(value),
            symbol: /[\p{P}\p{S}]/u.test(value),
        };
        const tooLong = encoder.encode(value).length > 72;
        const message = tooLong ? 'Use a shorter password. The limit is 72 bytes.' :
            value && !checks.length ? 'Use at least 12 characters.' : '';
        password.setCustomValidity(message);
        error.textContent = tooLong ? message : '';
        error.classList.toggle('is-error', tooLong);
        rules.forEach(rule => {
            const met = checks[rule.dataset.rule];
            rule.classList.toggle('is-met', met);
            rule.setAttribute('aria-label', rule.textContent.trim() + (met ? ', met' : ', not met'));
        });
        meter.value = Object.values(checks).filter(Boolean).length;
        meter.classList.toggle('is-valid', checks.length && !tooLong);

        const mismatch = confirm.value !== '' && confirm.value !== value;
        confirm.setCustomValidity(mismatch ? 'Passwords do not match.' : '');
        match.textContent = !confirm.value ? '' : mismatch ? 'Passwords do not match.' : 'Passwords match.';
        match.classList.toggle('is-error', mismatch);
    }

    meter.hidden = false;
    group.addEventListener('input', update);
    group.addEventListener('change', update);
    window.addEventListener('pageshow', update);
    update();
});
