import QRCode from 'qrcode';

const root = document.querySelector('[data-qr-tracking]');
if (root) {
    const get = name => root.querySelector(`[data-${name}]`);
    const token = document.querySelector('[data-tracking-form] input[name="_token"]')?.value;
    let selected = null;
    let refreshTimer, pollTimer, countdownTimer;
    let generation = 0;
    let active = false;

    async function post(url, body = {}) {
        const response = await fetch(url, { method: 'POST', cache: 'no-store', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(body) });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || 'Unable to retrieve attendance.');
        return data;
    }

    function stop() {
        generation++;
        selected = null;
        clearTimeout(refreshTimer);
        clearInterval(countdownTimer);
        get('display').hidden = true;
        get('qr').getContext('2d').clearRect(0, 0, get('qr').width, get('qr').height);
    }

    async function refresh() {
        if (!selected || document.hidden || !navigator.onLine) { stop(); return; }
        const current = generation;
        try {
            const result = await post(root.dataset.issueUrl, { meeting: selected.id });
            if (current !== generation) return;
            if (result.checked_in_at) { stop(); get('status').textContent = 'Attendance confirmed.'; await load(); return; }
            await QRCode.toCanvas(get('qr'), result.token, { width: 240, margin: 4, errorCorrectionLevel: 'M' });
            if (current !== generation) return;
            get('display').hidden = false;
            const end = Date.parse(result.expires_at);
            clearInterval(countdownTimer);
            const tick = () => {
                const remaining = Math.max(0, Math.ceil((end - Date.now()) / 1000));
                get('countdown').textContent = `Expires in ${remaining}s`;
                if (!remaining) get('display').hidden = true;
            };
            tick();
            countdownTimer = setInterval(tick, 1000);
            refreshTimer = setTimeout(refresh, 20000);
        } catch (error) {
            if (current === generation) { stop(); get('status').textContent = error.message; }
        }
    }

    async function load() {
        if (!active || document.hidden || !navigator.onLine) return;
        try {
            const data = await post(root.dataset.meetingsUrl);
            if (!active) return;
            get('progress').textContent = `${data.attendance_streak} consecutive qualifying meetings attended. Attendance is informational.`;
            get('meetings').replaceChildren();
            const today = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });
            let available = false;
            for (const meeting of data.meetings) {
                const row = document.createElement('li'); row.className = 'py-2';
                const title = document.createElement('p'); title.className = 'font-semibold'; title.textContent = meeting.title;
                const detail = document.createElement('p'); detail.className = 'text-sm';
                const start = new Date(meeting.starts_at);
                const status = meeting.status === 'cancelled' ? 'Cancelled' : meeting.closed || meeting.status === 'finalized' ? (meeting.present ? 'Present' : 'Absent') : meeting.checked_in_at ? 'Checked in (awaiting finalization)' : meeting.open ? 'Check-in open' : 'Scheduled';
                const timeIn = meeting.checked_in_at ? ` · Time-in ${new Date(meeting.checked_in_at).toLocaleString('en-PH', { timeZone: 'Asia/Manila' })}` : '';
                detail.textContent = `${start.toLocaleString('en-PH', { timeZone: 'Asia/Manila' })}${meeting.location ? ` · ${meeting.location}` : ''} · ${status}${timeIn}`;
                row.append(title, detail);
                if (meeting.open && start.toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' }) === today) {
                    available = true;
                    const button = document.createElement('button'); button.type = 'button'; button.className = 'text-sm font-semibold text-blue-700 underline min-h-11'; button.textContent = 'Show my attendance QR';
                    button.addEventListener('click', () => { stop(); selected = meeting; get('title').textContent = meeting.title; get('status').textContent = ''; refresh(); });
                    row.append(button);
                }
                get('meetings').append(row);
            }
            if (selected && !data.meetings.some(m => m.id === selected.id && m.open)) stop();
            if (!data.meetings.some(m => m.status === 'scheduled' && new Date(m.starts_at) > new Date())) {
                const message = document.createElement('li'); message.className = 'py-2 text-sm'; message.textContent = 'No upcoming membership meeting scheduled yet.'; get('meetings').append(message);
            }
            get('status').textContent = available ? '' : data.meetings.some(m => m.checked_in_at && new Date(m.starts_at).toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' }) === today) ? 'Attendance confirmed today.' : 'No attendance QR available today.';
        } catch (error) { stop(); get('status').textContent = error.message; }
    }

    get('stop').addEventListener('click', stop);
    get('refresh')?.addEventListener('click', load);
    window.addEventListener('assocmap-tracking-ready', () => { active = true; clearInterval(pollTimer); load(); pollTimer = setInterval(load, 30000); });
    window.addEventListener('assocmap-tracking-reset', () => { active = false; stop(); clearInterval(pollTimer); get('meetings').replaceChildren(); get('progress').textContent = ''; get('status').textContent = ''; post(root.dataset.resetUrl).catch(() => {}); });
    window.addEventListener('offline', () => { stop(); get('status').textContent = 'Reconnect to continue. Attendance has not been confirmed.'; });
    window.addEventListener('online', load);
    document.addEventListener('visibilitychange', () => { if (document.hidden) stop(); else load(); });
    window.addEventListener('pagehide', stop);
}
