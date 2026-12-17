// Keep simulated applications in this browser tab; never send images or form data to the server.
(() => {
    const storageKey = 'assocmap-development-application-preview';
    const sequenceKey = `${storageKey}-sequence`;
    const value = selector => document.querySelector(selector)?.value?.trim() || '';
    const personal = name => value(`[data-ocr-field="${name}"]`);
    const randomHex = bytes => Array.from(crypto.getRandomValues(new Uint8Array(bytes)), byte => byte.toString(16).padStart(2, '0')).join('').toUpperCase();
    function applicationDetails(now) {
        const details = {
            id_type: value('[data-id-type]'), first_name: personal('first_name'), middle_name: personal('middle_name'),
            last_name: personal('last_name'), suffix: personal('suffix'), birth_date: personal('birth_date'), sex: personal('sex'),
            mobile: value('[name="mobile"]'), email: value('[name="email"]'), municipality: value('[data-label="Municipality *"]'),
            barangay: document.querySelector('[data-label="Barangay *"]')?.selectedOptions?.[0]?.textContent ?? '',
            address: value('[data-label="Sitio or street address *"]'),
            fishing_activity: value('[name="fishing_activity"]'),
            fishing_activity_other: value('[name="fishing_activity_other"]'), livelihood: value('[data-livelihood]'), reason: value('[data-reason]'),
        };
        if (document.querySelector('[data-privacy-check]')?.checked) details.privacy_accepted_at = now.toISOString();
        return details;
    }
    function allocateTrackingNumber(now) {
        const dateParts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(now).map(part => [part.type, part.value]));
        const initials = [personal('first_name'), personal('last_name')].map(name => name.normalize('NFD').replace(/[^A-Za-z]/g, '').slice(0, 1).toUpperCase() || 'X').join('');
        // The TEST prefix prevents a simulated number being mistaken for a real submission.
        const day = `${dateParts.year}${dateParts.month}${dateParts.day}`;
        const previous = JSON.parse(sessionStorage.getItem(sequenceKey) || 'null');
        const number = previous?.day === day ? previous.number + 1 : 1;
        const tracking = `TEST-${initials}-${day}-${String(number).padStart(6, '0')}-${randomHex(16)}`;
        return { day, number, tracking };
    }
    function create() {
        const now = new Date();
        const { day, number, tracking } = allocateTrackingNumber(now);
        const details = applicationDetails(now);
        const selected = document.querySelector('[data-association]');
        const documents = [...document.querySelectorAll('[data-document]')].filter(input => input.files?.length)
            .map(input => ({ type: input.dataset.documentName, name: input.files[0].name }));
        const association = selected?.dataset?.associationName ?? selected?.selectedOptions?.[0]?.textContent ?? 'Association not selected';
        const preview = { application: { tracking_number: tracking, association, status: 'submitted', submitted_at: now.toISOString(), verified_at: null, decided_at: null, details, documents } };
        sessionStorage.setItem(sequenceKey, JSON.stringify({ day, number }));
        sessionStorage.setItem(storageKey, JSON.stringify(preview));
        return preview;
    }
    function lookup(tracking) {
        const preview = JSON.parse(sessionStorage.getItem(storageKey) || 'null');
        return preview && preview.application.tracking_number === tracking.trim().toUpperCase() ? preview.application : null;
    }
    window.AssocMapDevelopmentApplicationPreview = { create, lookup, clear: () => { sessionStorage.removeItem(storageKey); sessionStorage.removeItem(sequenceKey); } };
})();
