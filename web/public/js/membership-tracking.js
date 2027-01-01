// Render the application after the complete tracking number is verified.
(() => {
    const form = document.querySelector('[data-tracking-form]');
    const message = document.querySelector('[data-tracking-message]');
    const invalidNumber = 'Check the complete tracking number on your receipt, including the private 32-character code. If you lost it, request a replacement below.';
    const result = document.querySelector('[data-tracking-result]');
    const entry = document.querySelector('[data-tracking-entry]');
    const signedIn = form.dataset.signedIn === 'true';
    const field = name => document.querySelector(`[data-tracking-${name}]`);
    const accessLabels = {
        awaiting_approval: 'Awaiting application approval',
        pending_review: 'Pending administrative review',
        claimable: 'Approved and eligible for activation',
        linkable: 'Eligible to link your account',
        active: 'Active account access',
        unavailable: 'Account access unavailable',
    };
    const outcomes = { pending: 'Pending Finalization', attended: 'Attended', missed: 'Missed' };
    const finalEvents = new Map([['approved', 'Application approved'], ['declined', 'Application declined'], ['withdrawn', 'Application withdrawn']]);
    const statusLabels = { submitted: 'Submitted', verified: 'Verified', approved: 'Approved', declined: 'Declined', returned: 'Returned for correction', withdrawn: 'Withdrawn' };
    const date = value => {
        if (!value) return 'Not available';
        const normalized = value.replace(' ', 'T');
        const hasOffset = /(?:Z|[+-]\d{2}(?::?\d{2})?)$/i.test(normalized);
        const parsed = new Date(hasOffset ? normalized : `${normalized}Z`);
        return Number.isNaN(parsed.getTime()) ? 'Not available' : `${parsed.toLocaleString('en-PH', {timeZone:'Asia/Manila', dateStyle:'medium', timeStyle:'short'})} (Philippine time)`;
    };
    function renderMeetings(list, meetings, empty) {
        list.replaceChildren();
        for (const meeting of meetings.length ? meetings : [null]) {
            const item = document.createElement('li');
            item.className = 'flex flex-wrap items-center justify-between gap-2 py-3';
            if (meeting) {
                const info = document.createElement('div');
                info.className = 'min-w-0 break-words';
                const title = document.createElement('strong');
                title.textContent = meeting.title;
                const time = document.createElement('p');
                time.className = 'mt-1 text-xs leading-5 text-slate-600';
                time.textContent = [date(meeting.starts_at), meeting.location].filter(Boolean).join(' - ');
                info.append(title, time);
                item.append(info);
                if (meeting.outcome) {
                    const badge = document.createElement('span');
                    badge.className = 'rounded-lg bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-800';
                    badge.textContent = outcomes[meeting.outcome];
                    item.append(badge);
                }
            } else item.textContent = empty;
            list.append(item);
        }
    }

    function renderAttendance({ attendance, status }) {
        field('progress').hidden = !attendance;
        field('records').hidden = !attendance;
        field('schedule').hidden = !attendance || finalEvents.has(status);
        field('count').textContent = attendance ? `${attendance.streak}/3` : '';
        if (!attendance) {
            field('rule').textContent = 'Attendance records are unavailable. Contact the association for an update.';
            return;
        }
        field('progress').value = attendance.streak;
        field('rule').textContent = finalEvents.has(status)
            ? 'Attendance at the time of the decision. Later meetings and finalizations are excluded.'
            : 'Attend three qualifying meetings in a row. A finalized absence resets the count. Pending meetings pause progress until finalized or cancelled.';
        renderMeetings(field('history'), attendance.history, 'No qualifying meetings have started yet.');
        renderMeetings(field('upcoming'), attendance.upcoming, 'No upcoming qualifying meetings scheduled.');
    }

    function nextAction({ status, account_access: access, attendance, actions = [] }) {
        if (status === 'returned') return 'Use Manage application to verify your email and resubmit. Keep attending meetings.';
        if (status === 'withdrawn') return 'You withdrew this application. A new application starts at zero attendance.';
        if (status === 'declined') return 'This application is closed. Contact the association if you have questions.';
        if (status === 'approved') {
            if (actions.includes('link') && !signedIn) return access === 'claimable'
                ? 'Claim a new account or link your previous account under Manage Application.'
                : 'If you have a previous account, link it under Manage Application. Otherwise, contact your association.';
            if (access === 'linkable') return signedIn
                ? 'Confirm your roster name, then use the link sent to your account email.'
                : 'Sign in with your existing Association Account to link this membership.';
            if (signedIn && access === 'active') return 'Use the Association Account linked to this membership to open the workspace.';
            if (access === 'active') return 'Sign in to open your association workspace.';
            if (access === 'claimable') return 'Use your roster name and birth date to activate a new account. Already have an Association Account? Sign in to link it.';
            if (access === 'pending_review') return 'Wait for an administrator to review your account request. Check back here for updates.';
            return 'Contact your association for help with account access.';
        }
        if (!attendance) return 'Contact the association for meeting and verification updates.';
        if (attendance.pending || attendance.history.some(meeting => meeting.outcome === 'pending')) {
            return 'Pending Finalization. Your progress is saved. Continue attending qualifying meetings while the Secretary finalizes attendance.';
        }
        if (attendance.streak === 3) return status === 'submitted'
            ? 'Attendance is complete. Wait for Field Officer verification.'
            : 'Your attendance is complete. Contact your Field Officer for an eligibility review if approval is still pending.';
        return attendance.upcoming.length ? 'Attend the next qualifying meeting listed below.' : 'Ask your association when the next qualifying meeting will take place.';
    }

    function renderTimeline(application) {
        const timeline = document.querySelector('[data-tracking-timeline]');
        timeline.replaceChildren();
        const events = [['Application submitted', application.submitted_at]];
        if (application.verified_at) events.push(['Application verified', application.verified_at]);
        const decision = finalEvents.get(application.status);
        if (application.decided_at && decision) events.push([decision, application.decided_at]);
        for (const [title, timestamp] of events) {
            const item = document.createElement('li'); item.className = 'flex items-start gap-3';
            const marker = document.createElement('span'); marker.className = 'flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-emerald-200 bg-emerald-50 font-bold text-emerald-700'; marker.setAttribute('aria-hidden', 'true'); marker.textContent = '✓';
            const content = document.createElement('div'); content.className = 'min-w-0';
            const text = document.createElement('p'); text.className = 'text-sm font-bold text-[#00274e]'; text.textContent = title;
            const time = document.createElement('p'); time.className = 'mt-1 text-xs leading-5 text-slate-600'; time.textContent = date(timestamp);
            content.append(text, time); item.append(marker, content); timeline.append(item);
        }
        if (!decision) {
            const next = document.createElement('li'); next.className = 'flex items-start gap-3 text-sm text-slate-600';
            const marker = document.createElement('span'); marker.className = 'flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-slate-200 bg-slate-100'; marker.setAttribute('aria-hidden', 'true'); marker.textContent = '…';
            const text = document.createElement('span'); text.className = 'pt-1'; text.textContent = 'Awaiting the next recorded update'; next.append(marker, text); timeline.append(next);
        }
    }
    const management = field('management');
    const returning = document.querySelector('[data-returning-member]');
    function manage(application) {
        if (!management) return;
        const actions = application.actions || [];
        for (const control of management.querySelectorAll('[data-action]')) {
            control.hidden = !actions.includes(control.dataset.action);
            control.querySelector('[name="context"]').value = application.context || '';
        }
        if (actions.includes('link') && !signedIn) field('existing').hidden = true;
        management.hidden = !actions.length && field('claim-link').hidden && field('existing').hidden;
    }
    returning?.addEventListener('submit', async event => {
        event.preventDefault();
        const button = returning.querySelector('button');
        if (button.disabled) return;
        const error = returning.querySelector('[data-return-error]');
        const version = requestVersion;
        button.disabled = true;
        const original = button.textContent;
        button.textContent = 'Linking…';
        error.textContent = 'Checking your account…';
        try {
            const response = await fetch(returning.action, { method: 'POST', body: new FormData(returning), cache: 'no-store', headers: { Accept: 'application/json' } });
            if (version !== requestVersion) return;
            if (!response.ok) {
                error.textContent = response.status === 429 ? 'Too many attempts. Wait a minute and try again.'
                    : 'Unable to link this membership. Check your details or track your application again.';
                return;
            }
            const data = await response.json();
            if (version !== requestVersion || !data.message) return;
            returning.reset();
            management.hidden = true;
            field('claim-status').textContent = data.message;
            field('next').textContent = 'Sign in with your existing account. Existing restrictions still apply.';
            field('login').hidden = signedIn;
            field('next').scrollIntoView({block: 'center'});
        } catch {
            if (version === requestVersion) error.textContent = 'Unable to connect. Please try again.';
        } finally {
            button.textContent = original;
            returning.elements.password.value = '';
            button.disabled = false;
        }
    });
    function display(application) {
        const heading = document.querySelector('[data-tracking-association]');
        heading.textContent = application.association;
        field('status').textContent = `Current status: ${statusLabels[application.status] || 'Unavailable'}`;
        field('status').className = 'inline-flex rounded-full px-3 py-1 text-sm font-semibold ' + ({
            submitted: 'bg-blue-50 text-blue-800', verified: 'bg-indigo-50 text-indigo-800',
            approved: 'bg-emerald-50 text-emerald-800', declined: 'bg-red-50 text-red-800', returned: 'bg-amber-50 text-amber-900', withdrawn: 'bg-slate-100 text-slate-800',
        }[application.status] || 'bg-slate-100 text-slate-800');
        field('submitted').textContent = date(application.submitted_at);
        field('verification').textContent = application.verified_at ? 'Verified' : finalEvents.has(application.status) ? 'Not recorded' : 'Pending verification';
        field('next').textContent = nextAction(application);
        renderTimeline(application);
        renderAttendance(application);
        field('claim-status').textContent = application.actions?.includes('link') && application.account_access === 'unavailable'
            ? 'Previous account verification required' : accessLabels[application.account_access] || accessLabels.unavailable;
        field('claim-link').hidden = signedIn || application.status !== 'approved' || application.account_access !== 'claimable';
        field('existing').hidden = application.status !== 'approved'
            || !(application.account_access === 'linkable' || (!signedIn && application.account_access === 'claimable'));
        field('login').hidden = signedIn || application.status !== 'approved' || application.account_access !== 'active';
        manage(application);
        form.reset();
        entry.hidden = true; result.hidden = false; heading.focus();
    }
    function reset() {
        requestVersion++;
        if (management) {
            management.hidden = true;
            returning.reset();
            returning.closest('details').open = false;
            returning.querySelector('[data-return-error]').textContent = '';
            for (const token of management.querySelectorAll('[name="context"]')) token.value = '';
        }
        result.hidden = true; entry.hidden = false;
        for (const name of ['association', 'status', 'submitted', 'verification', 'next', 'count', 'rule', 'claim-status']) field(name).textContent = '';
        for (const name of ['timeline', 'history', 'upcoming']) field(name).replaceChildren();
        field('claim-link').hidden = field('existing').hidden = field('login').hidden = true;
        field('progress').value = 0;
        form.reset(); message.textContent = '';
    }
    let requestVersion = 0;
    window.addEventListener('pagehide', () => {
        requestVersion++;
        form.querySelector('[type="submit"]').disabled = false;
        form.querySelector('[type="submit"]').removeAttribute?.('aria-busy');
        reset();
    });
    document.querySelector('[data-tracking-reset]').addEventListener('click', () => { reset(); form.querySelector('[name="tracking_number"]').focus(); });
    function findPreview() {
        const data = new FormData(form);
        const preview = window.AssocMapDevelopmentApplicationPreview.lookup(data.get('tracking_number'));
        if (!preview) throw new Error(invalidNumber);
        return preview;
    }

    async function fetchApplication() {
        const response = await fetch(form.action, {method:'POST', body:new FormData(form), cache:'no-store', headers:{Accept:'application/json'}})
            .catch(() => null);
        if (!response) throw new Error('Unable to connect. Please try again.');
        if (response.status === 429) throw new Error('Too many attempts. Please wait a moment and try again.');
        if (response.status === 422) throw new Error(invalidNumber);
        if (!response.ok) throw new Error('Unable to find your application. Refresh and try again.');
        return response.json().catch(() => { throw new Error('Unable to load your application. Refresh and try again.'); });
    }
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('[type="submit"]');
        if (button.disabled) return;
        result.hidden = true; message.textContent = 'Finding your application…';
        button.disabled = true;
        button.setAttribute?.('aria-busy', 'true');
        const version = ++requestVersion;
        try {
            const previewControl = document.querySelector('[data-development-test-mode]');
            const previewEnabled = previewControl && window.AssocMapDevelopmentTesting?.enabled();
            const application = previewEnabled ? findPreview() : await fetchApplication();
            if (version !== requestVersion) return;
            display(application);
            message.textContent = '';
        } catch (error) {
            if (version === requestVersion) message.textContent = error.message || 'Unable to connect. Please try again.';
        } finally {
            if (version === requestVersion) {
                button.disabled = false;
                button.removeAttribute?.('aria-busy');
            }
        }
    });
    window.addEventListener('assocmap-development-testing-change', event => { if (!event.detail.enabled && !result.hidden) reset(); });
})();
