// Render the application after the complete tracking number is verified.
(() => {
    const form = document.querySelector('[data-tracking-form]');
    const message = document.querySelector('[data-tracking-message]');
    const result = document.querySelector('[data-tracking-result]');
    const entry = document.querySelector('[data-tracking-entry]');
    const groups = {
        personal: [['first_name', 'First name'], ['middle_name', 'Middle name'], ['last_name', 'Last name'], ['suffix', 'Suffix'], ['birth_date', 'Birth date'], ['sex', 'Sex'], ['id_type', 'ID type']],
        contact: [['mobile', 'Mobile number'], ['email', 'Email'], ['municipality', 'Municipality'], ['barangay', 'Barangay'], ['address', 'Sitio or street address']],
        livelihood: [['fishr', 'FishR number'], ['rsbsa', 'RSBSA number'], ['fishing_activity', 'Fishing activity'], ['fishing_activity_other', 'Other fishing activity'], ['livelihood', 'Livelihood background'], ['reason', 'Reason for applying']],
    };
    const statusLabels = { submitted: 'Submitted', verified: 'Verified', approved: 'Approved', declined: 'Declined' };
    const date = value => {
        if (!value) return 'Not available';
        const normalized = value.replace(' ', 'T');
        const hasOffset = /(?:Z|[+-]\d{2}(?::?\d{2})?)$/i.test(normalized);
        const parsed = new Date(hasOffset ? normalized : `${normalized}Z`);
        return Number.isNaN(parsed.getTime()) ? 'Not available' : `${parsed.toLocaleString('en-PH', {timeZone:'Asia/Manila', dateStyle:'medium', timeStyle:'short'})} (Philippine time)`;
    };
    function renderFields(details) {
        for (const [group, fields] of Object.entries(groups)) {
            const list = document.querySelector(`[data-tracking-group="${group}"]`);
            list.replaceChildren();
            for (const [key, label] of fields) {
                // Earlier applications may still include registration details.
                if ((key === 'fishr' || key === 'rsbsa') && !details[key]) continue;
                const item = document.createElement('div');
                item.className = ['address', 'livelihood', 'reason'].includes(key) ? 'min-w-0 sm:col-span-2' : 'min-w-0';
                const name = document.createElement('dt'); name.className = 'text-xs font-semibold text-slate-600'; name.textContent = label;
                const value = document.createElement('dd'); value.className = 'mt-1 whitespace-pre-wrap break-words text-sm leading-6 text-slate-800'; value.textContent = details[key] || 'Not provided';
                item.append(name, value); list.append(item);
            }
        }
    }
    function display(application) {
        const heading = document.querySelector('[data-tracking-association]');
        heading.textContent = application.association;
        document.querySelector('[data-tracking-number]').textContent = application.tracking_number;
        document.querySelector('[data-tracking-status]').textContent = `Current status: ${statusLabels[application.status] || 'Unavailable'}`;
        document.querySelector('[data-tracking-submitted]').textContent = date(application.submitted_at);
        const timeline = document.querySelector('[data-tracking-timeline]');
        timeline.replaceChildren();
        const events = [['Application submitted', application.submitted_at]];
        if (application.verified_at) events.push(['Application verified', application.verified_at]);
        if (application.decided_at && ['approved', 'declined'].includes(application.status)) events.push([application.status === 'approved' ? 'Application approved' : 'Application declined', application.decided_at]);
        for (const [title, timestamp] of events) {
            const item = document.createElement('li'); item.className = 'flex items-start gap-3';
            const marker = document.createElement('span'); marker.className = 'flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-emerald-200 bg-emerald-50 font-bold text-emerald-700'; marker.setAttribute('aria-hidden', 'true'); marker.textContent = 'âœ“';
            const content = document.createElement('div'); content.className = 'min-w-0';
            const text = document.createElement('p'); text.className = 'text-sm font-bold text-[#00274e]'; text.textContent = title;
            const time = document.createElement('p'); time.className = 'mt-1 text-xs leading-5 text-slate-600'; time.textContent = date(timestamp);
            content.append(text, time);
            if (title === 'Application declined' && application.decline_reason) {
                const reason = document.createElement('p');
                reason.className = 'mt-1 text-sm text-slate-700';
                reason.textContent = application.decline_reason;
                content.append(reason);
            }
            item.append(marker, content); timeline.append(item);
        }
        if (!['approved', 'declined'].includes(application.status)) {
            const next = document.createElement('li'); next.className = 'flex items-start gap-3 text-sm text-slate-600';
            const marker = document.createElement('span'); marker.className = 'flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-slate-200 bg-slate-100'; marker.setAttribute('aria-hidden', 'true'); marker.textContent = 'â€¦';
            const text = document.createElement('span'); text.className = 'pt-1'; text.textContent = 'Awaiting the next recorded update'; next.append(marker, text); timeline.append(next);
        }
        const claim = document.querySelector('[data-tracking-claim]');
        claim.hidden = application.status !== 'approved';
        document.querySelector('[data-tracking-claim-status]').textContent = application.account_linked
            ? 'Your membership is linked to an account.'
            : 'Your membership is approved. Claim your account using your roster email.';
        document.querySelector('[data-tracking-claim-link]').hidden = !!application.account_linked;
        renderFields(application.details);
        const documents = document.querySelector('[data-tracking-documents]'); documents.replaceChildren();
        for (const doc of application.documents.length ? application.documents : [{type:'No supporting documents provided.'}]) {
            const item = document.createElement('li'); item.className = 'break-words rounded-lg bg-slate-50 px-3 py-2 leading-6'; item.textContent = doc.type + (doc.name ? `: ${doc.name}` : ''); documents.append(item);
        }
        document.querySelector('[data-tracking-privacy]').textContent = application.details.privacy_accepted_at ? date(application.details.privacy_accepted_at) : 'Not available';
        entry.hidden = true; result.hidden = false; heading.focus();
        window.dispatchEvent(new CustomEvent('assocmap-tracking-ready'));
    }
    function reset() {
        window.dispatchEvent(new CustomEvent('assocmap-tracking-reset'));
        result.hidden = true; entry.hidden = false;
        for (const selector of ['[data-tracking-association]', '[data-tracking-number]', '[data-tracking-status]', '[data-tracking-submitted]', '[data-tracking-privacy]']) document.querySelector(selector).textContent = '';
        for (const selector of ['[data-tracking-timeline]', '[data-tracking-documents]', ...Object.keys(groups).map(key => `[data-tracking-group="${key}"]`)]) document.querySelector(selector).replaceChildren();
        form.reset(); message.textContent = '';
    }
    document.querySelector('[data-tracking-reset]').addEventListener('click', () => { reset(); form.querySelector('[name="tracking_number"]').focus(); });
    form.addEventListener('submit', async event => {
        event.preventDefault(); result.hidden = true; message.textContent = 'Finding your applicationâ€¦';
        const button = form.querySelector('[type="submit"]'); button.disabled = true;
        try {
            if (document.querySelector('[data-development-test-mode]') && window.AssocMapDevelopmentTesting?.enabled()) {
                const data = new FormData(form);
                const preview = window.AssocMapDevelopmentApplicationPreview.lookup(data.get('tracking_number'));
                if (!preview) throw new Error('The tracking number is incorrect.');
                display(preview); message.textContent = ''; return;
            }
            const response = await fetch(form.dataset.url, {method:'POST', body:new FormData(form), cache:'no-store', headers:{Accept:'application/json'}});
            if (response.status === 429) throw new Error('Too many attempts. Please wait a moment and try again.');
            const payload = await response.json();
            if (!response.ok) throw new Error(payload.message || 'Unable to find your application.');
            display(payload); message.textContent = '';
        } catch (error) { message.textContent = error.message || 'Unable to connect. Please try again.'; }
        finally { button.disabled = false; }
    });
    window.addEventListener('assocmap-development-testing-change', event => { if (!event.detail.enabled && !result.hidden) reset(); });
})();
