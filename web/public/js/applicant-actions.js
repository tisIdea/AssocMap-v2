(() => {
    const dialog = document.querySelector('[data-withdrawal]');
    if (dialog) {
        dialog.showModal();
        document.querySelector('[data-open-withdrawal]').addEventListener('click', () => dialog.showModal());
        dialog.addEventListener('cancel', event => {
            event.preventDefault();
            document.querySelector('#cancel-action').requestSubmit();
        });
    }

    for (const form of document.querySelectorAll('.self-service form')) {
        form.addEventListener('submit', event => {
            if (form.hasAttribute('aria-busy')) {
                event.preventDefault();
                return;
            }
            form.setAttribute('aria-busy', 'true');
            // Preserve the clicked submitter's name and value in the request.
            event.submitter?.setAttribute('aria-disabled', 'true');
        });
    }
    window.addEventListener('pageshow', event => {
        if (event.persisted) location.replace(document.querySelector('.self-link').href);
    });
})();
