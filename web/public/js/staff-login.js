// Controls interactions on the staff sign-in page.
function initStaffLogin() {
    const password = document.getElementById('staff-password');
    const toggle = document.getElementById('staff-password-toggle');
    if (!password || !toggle) return;
    toggle.hidden = false;
    toggle.addEventListener('click', () => {
        const show = password.type === 'password';
        password.type = show ? 'text' : 'password';
        toggle.querySelector('span').textContent = show ? 'Hide' : 'Show';
        toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
    const form = document.querySelector('[data-staff-login]');
    const testControl = document.querySelector('[data-development-test-mode]');
    if (!form || !testControl) return;
    let testMode = Boolean(window.AssocMapDevelopmentTesting?.enabled());
    const updateMode = enabled => { testMode = enabled; form.noValidate = enabled; };
    updateMode(testMode);
    window.addEventListener('assocmap-development-testing-change', event => updateMode(Boolean(event.detail.enabled)));
    form.addEventListener('submit', event => {
        if (!testMode) return;
        const email = document.getElementById('staff-email');
        // Entered credentials must follow the normal sign-in flow even in local preview mode.
        if (email?.value.trim() || password.value) return;
        event.preventDefault();
        window.location.assign(form.dataset.adminUrl);
    });
}

initStaffLogin();
