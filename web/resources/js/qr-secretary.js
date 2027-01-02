import jsQR from 'jsqr';

const root = document.querySelector('[data-qr-secretary]');
if (root) {
    const get = name => root.querySelector(`[data-${name}]`);
    const status = message => { get('status').textContent = message; };
    const video = get('video');
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    let stream, timer, receipt, version, busy = false;

    async function post(url, data = {}) {
        if (!navigator.onLine) throw new Error('Reconnect before recording attendance.');
        const response = await fetch(url, { method: 'POST', cache: 'no-store', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.querySelector('input[name="_token"]').value }, body: JSON.stringify(data) });
        const body = await response.json();
        if (!response.ok) throw new Error(body.message || 'Attendance request failed.');
        return body;
    }

    function stopCamera() {
        clearTimeout(timer);
        stream?.getTracks().forEach(track => track.stop());
        stream = null;
        if (video) { video.srcObject = null; video.hidden = true; }
    }

    async function action(callback) {
        if (busy) return;
        busy = true;
        try { await callback(); } catch (error) { status(error.message); } finally { busy = false; }
    }

    async function scanFrame() {
        if (!stream || document.hidden) { stopCamera(); return; }
        if (video.readyState >= 2 && video.videoWidth) {
            canvas.width = video.videoWidth; canvas.height = video.videoHeight;
            ctx.drawImage(video, 0, 0);
            const pixels = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const code = jsQR(pixels.data, pixels.width, pixels.height, { inversionAttempts: 'dontInvert' });
            if (code) {
                stopCamera();
                await action(async () => {
                    const result = await post(root.dataset.scanUrl, { token: code.data });
                    if (result.checked_in_at) { status('Already recorded.'); return; }
                    receipt = result.receipt;
                    get('name').textContent = result.name;
                    get('preview').hidden = false;
                    get('scan').disabled = true;
                    status('Verify the applicant, then confirm attendance.');
                    get('confirm').focus();
                });
                return;
            }
        }
        timer = setTimeout(scanFrame, 150);
    }

    get('open')?.addEventListener('click', () => action(async () => { await post(root.dataset.openUrl); location.reload(); }));
    get('scan')?.addEventListener('click', () => action(async () => {
        stopCamera();
        if (!navigator.mediaDevices?.getUserMedia) throw new Error('Camera access requires HTTPS and a supported browser.');
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
        video.srcObject = stream; video.hidden = false;
        await video.play();
        status('Point the camera at the applicant’s QR.');
        timer = setTimeout(scanFrame, 150);
    }));

    async function finish(cancel) {
        if (!receipt) return;
        await action(async () => {
            const result = await post(root.dataset.confirmUrl, { receipt, cancel });
            receipt = null;
            get('preview').hidden = true;
            get('scan').disabled = false;
            status(result.checked_in_at ? `Attendance recorded${result.name ? ` for ${result.name}` : ''} at ${new Date(result.checked_in_at).toLocaleString('en-PH', { timeZone: 'Asia/Manila' })}.` : 'Scan cancelled.');
            get('scan').focus();
        });
    }
    get('confirm')?.addEventListener('click', () => finish(false));
    get('cancel')?.addEventListener('click', () => finish(true));
    get('summary')?.addEventListener('click', () => action(async () => {
        stopCamera();
        const data = await post(root.dataset.summaryUrl);
        version = data.version;
        get('counts').textContent = `${data.present} Present · ${data.absent} Absent`;
        get('applicants').replaceChildren();
        for (const applicant of data.applicants) {
            const row = document.createElement('li'); row.className = 'py-2';
            row.textContent = `${applicant.first_name} ${applicant.last_name} — ${applicant.checked_in_at ? `Present · ${new Date(applicant.checked_in_at).toLocaleString('en-PH', { timeZone: 'Asia/Manila' })}` : 'Absent'}`;
            get('applicants').append(row);
        }
        get('review').hidden = false;
        status('Review this summary before permanently closing attendance.');
        get('close').focus();
    }));
    get('close')?.addEventListener('click', () => action(async () => { await post(root.dataset.summaryUrl, { version }); location.reload(); }));
    window.addEventListener('pagehide', stopCamera);
    window.addEventListener('offline', () => { stopCamera(); status('Reconnect to continue.'); });
    document.addEventListener('visibilitychange', () => { if (document.hidden) stopCamera(); });
}
