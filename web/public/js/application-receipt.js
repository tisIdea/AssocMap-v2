// Present the same receipt fields for saved and simulated applications.
(() => {
    function populate(prefix, application, accessCode) {
        const set = (field, value) => { document.querySelector(`[data-${prefix}receipt-${field}]`).textContent = value; };
        const submitted = application.submitted_at ? new Date(application.submitted_at) : null;
        const date = !submitted || Number.isNaN(submitted.getTime()) ? 'Unavailable' : new Intl.DateTimeFormat('en-US', {
            timeZone: 'Asia/Manila', year: 'numeric', month: 'long', day: 'numeric', hour: 'numeric', minute: '2-digit',
        }).format(submitted) + ' (Philippine time)';
        set('tracking', application.tracking_number);
        set('status', application.status === 'submitted' ? 'Submitted' : application.status);
        set('association', application.association || 'Association not selected');
        set('date', date);
        set('code', accessCode);
    }
    window.AssocMapApplicationReceipt = { populate };

    const confirmation = document.querySelector('#receipt-close-confirmation');
    if (!confirmation) return;
    let pendingReceipt = null;
    let destination = null;
    const warnBeforeLeaving = (receipt, url = null) => {
        pendingReceipt = receipt;
        destination = url;
        confirmation.showModal();
    };
    for (const receipt of document.querySelectorAll('#submission-receipt-dialog, #test-receipt-dialog')) {
        receipt.querySelector('[data-receipt-close]').addEventListener('click', () => warnBeforeLeaving(receipt));
        receipt.querySelector('[data-receipt-track]').addEventListener('click', event => {
            event.preventDefault();
            warnBeforeLeaving(receipt, event.currentTarget.href);
        });
        receipt.addEventListener('cancel', event => {
            event.preventDefault();
            warnBeforeLeaving(receipt);
        });
    }
    confirmation.querySelector('[data-receipt-keep]').addEventListener('click', () => confirmation.close());
    confirmation.querySelector('[data-receipt-confirm-close]').addEventListener('click', () => {
        const nextPage = destination;
        confirmation.close();
        pendingReceipt?.close();
        pendingReceipt = null;
        destination = null;
        if (nextPage) window.location.assign(nextPage);
    });
})();
