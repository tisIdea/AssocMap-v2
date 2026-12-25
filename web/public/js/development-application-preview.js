// Reconstruct simulated records from test receipt metadata only.
(() => {
    const storageKey = 'assocmap-development-application-preview';
    const sequenceKey = `${storageKey}-sequence`;
    const randomHex = bytes => Array.from(crypto.getRandomValues(new Uint8Array(bytes)), byte => byte.toString(16).padStart(2, '0')).join('').toUpperCase();
    function readReceipt() {
        const receipt = JSON.parse(sessionStorage.getItem(storageKey) || 'null');
        if (receipt?.application) sessionStorage.removeItem(storageKey);
        return /^TEST-EX-\d{8}-\d{6,}-[A-F0-9]{32}$/.test(receipt?.tracking_number ?? '') ? receipt : null;
    }
    function application(receipt) {
        return {
            tracking_number: receipt.tracking_number, submitted_at: receipt.submitted_at,
            association: 'TEST Association', status: 'submitted', verified_at: null, decided_at: null,
            account_access: 'awaiting_approval', attendance: { streak: 0, upcoming: [], history: [] },
        };
    }
    function create() {
        const now = new Date();
        const dateParts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit' })
            .formatToParts(now).map(part => [part.type, part.value]));
        const day = `${dateParts.year}${dateParts.month}${dateParts.day}`;
        const previous = JSON.parse(sessionStorage.getItem(sequenceKey) || 'null');
        const number = previous?.day === day ? previous.number + 1 : 1;
        const tracking = `TEST-EX-${day}-${String(number).padStart(6, '0')}-${randomHex(16)}`;
        const receipt = { tracking_number: tracking, submitted_at: now.toISOString() };
        sessionStorage.setItem(sequenceKey, JSON.stringify({ day, number }));
        sessionStorage.setItem(storageKey, JSON.stringify(receipt));
        return { application: application(receipt) };
    }
    function lookup(tracking) {
        const receipt = readReceipt();
        return receipt?.tracking_number === tracking.trim().toUpperCase() ? application(receipt) : null;
    }
    window.AssocMapDevelopmentApplicationPreview = { create, lookup, clear: () => {
        sessionStorage.removeItem(storageKey);
        sessionStorage.removeItem(sequenceKey);
    } };
})();
