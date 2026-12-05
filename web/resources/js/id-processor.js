import { createWorker } from 'tesseract.js';
import jsQR from 'jsqr';
import { readNationalId } from './id-ocr';
import { createLiveScanner } from './id-live';
import { findCard } from './id-detection';
import { createIdFieldState } from './id-field-state';

const root = document.querySelector('[data-id-capture]');
if (root) {
    const status = root.querySelector('[data-id-status]');
    const preview = root.querySelector('[data-id-preview]');
    const outline = root.querySelector('[data-id-outline]');
    const type = document.querySelector('[data-id-type]');
    const base = '/vendor/id-processing';
    const state = {
        front: { serial: 0, worker: null, message: '' },
        back: { serial: 0, worker: null, message: '' },
    };
    const frontFields = ['first_name', 'middle_name', 'last_name', 'suffix', 'birth_date'];
    let scannerPromise = null;
    const fieldState = createIdFieldState(name => document.querySelector(`[data-ocr-field="${name}"]`), [...frontFields, 'sex']);
    const fieldNames = side => side === 'front' ? frontFields : ['sex'];

    function clearFields(side) {
        fieldState.clear(fieldNames(side));
    }
    function message(side, text) {
        const kind = /could not|not detected|may be the|unavailable|readings disagreed/i.test(text) ? 'warning' : /detecting|reading/i.test(text) ? 'pending' : 'ready';
        state[side].message = text;
        state[side].kind = kind;
        if (root.dataset.idSide === side) { status.hidden = false; status.textContent = text; status.dataset.state = kind; }
        window.dispatchEvent(new CustomEvent('id-processing-result', { detail: { side, state: kind } }));
    }
    function cancel(side) {
        const item = state[side];
        item.serial++;
        item.message = '';
        item.kind = '';
        if (root.dataset.idSide === side) status.dataset.state = '';
        clearFields(side);
        if (root.dataset.idSide === side) { outline.hidden = true; outline.width = 0; outline.height = 0; }
        if (item.worker) { item.worker.terminate(); item.worker = null; }
    }
    window.addEventListener('id-capture-clear', event => cancel(event.detail.side));
    window.addEventListener('id-side-change', event => {
        outline.hidden = true;
        outline.width = 0;
        outline.height = 0;
        status.dataset.state = state[event.detail.side].kind || '';
        if (state[event.detail.side].message) { status.hidden = false; status.textContent = state[event.detail.side].message; }
    });

    function loadScript(url) {
        return new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = url;
            script.onload = resolve;
            script.onerror = () => reject(new Error('Scanner could not be loaded.'));
            document.head.append(script);
        });
    }
    function scanner() {
        if (!scannerPromise) scannerPromise = (async () => {
            await loadScript(`${base}/opencv.js`);
            let cv = await window.cv;
            if (!cv.Mat) await new Promise(resolve => { cv.onRuntimeInitialized = resolve; });
            window.cv = cv;
            await loadScript(`${base}/jscanify.js`);
            return { cv, tool: new window.jscanify() };
        })().catch(error => { scannerPromise = null; throw error; });
        return scannerPromise;
    }
    const liveScanner = createLiveScanner(root, scanner);
    window.addEventListener('id-camera-start', event => liveScanner.start(event.detail.video));
    window.addEventListener('id-camera-stop', () => liveScanner.stop());

    function loadImage(blob) {
        return new Promise((resolve, reject) => {
            const url = URL.createObjectURL(blob);
            const image = new Image();
            image.onload = () => { URL.revokeObjectURL(url); resolve(image); };
            image.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Image could not be opened.')); };
            image.src = url;
        });
    }
    function imageCanvas(image) {
        const source = document.createElement('canvas');
        const scale = Math.min(1, 2200 / Math.max(image.naturalWidth, image.naturalHeight));
        source.width = Math.round(image.naturalWidth * scale);
        source.height = Math.round(image.naturalHeight * scale);
        source.getContext('2d').drawImage(image, 0, 0, source.width, source.height);
        return source;
    }
    function detect(source, cv, tool) {
        const card = findCard(source, cv, tool);
        if (!card || card.fraction < .08) return null;
        const [tl, tr, br, bl] = card.points;
        const mat = cv.imread(source);
        const sourcePoints = cv.matFromArray(4, 1, cv.CV_32FC2, [tl.x,tl.y,tr.x,tr.y,bl.x,bl.y,br.x,br.y]);
        const targetPoints = cv.matFromArray(4, 1, cv.CV_32FC2, [0,0,1200,0,0,756,1200,756]);
        const transform = cv.getPerspectiveTransform(sourcePoints, targetPoints);
        const warped = new cv.Mat();
        try {
            cv.warpPerspective(mat, warped, transform, new cv.Size(1200, 756));
            const cropped = document.createElement('canvas');
            cv.imshow(cropped, warped);
            return { source, cropped, corners: card.points, estimated: card.estimated };
        } finally { mat.delete(); sourcePoints.delete(); targetPoints.delete(); transform.delete(); warped.delete(); }
    }
    function drawOutline(result) {
        outline.width = result.source.width;
        outline.height = result.source.height;
        const ctx = outline.getContext('2d');
        ctx.drawImage(result.source, 0, 0);
        ctx.strokeStyle = result.estimated ? '#ffcb57' : '#1de08c'; ctx.lineWidth = Math.max(4, outline.width / 180);
        ctx.beginPath();
        result.corners.forEach((point, index) => index ? ctx.lineTo(point.x, point.y) : ctx.moveTo(point.x, point.y));
        ctx.closePath(); ctx.stroke();
        for (const point of result.corners) { ctx.beginPath(); ctx.arc(point.x, point.y, Math.max(6, outline.width / 100), 0, Math.PI * 2); ctx.fillStyle = '#ffffff'; ctx.fill(); ctx.stroke(); }
        preview.hidden = true;
        outline.hidden = false;
    }
    window.addEventListener('id-capture-image', async event => {
        const side = event.detail.side;
        const item = state[side];
        const current = ++item.serial;
        clearFields(side);
        const allowed = fieldNames(side);
        const fieldSnapshot = fieldState.snapshot(allowed);
        try {
            message(side, `Detecting the ${side} image corners…`);
            const image = await loadImage(event.detail.blob);
            if (current !== item.serial) return;
            const source = imageCanvas(image);
            let result = null;
            try {
                const { cv, tool } = await scanner();
                if (current !== item.serial) return;
                result = detect(source, cv, tool);
            } catch (_) {
                // The original image can still be read when the outline scanner is unavailable.
            }
            if (current !== item.serial) return;
            const outlineFound = Boolean(result);
            if (!result) result = { source, cropped: source };
            if (outlineFound && root.dataset.idSide === side) drawOutline(result);
            if (type.value !== 'PhilSys ID') { message(side, 'Text reading currently supports the physical PhilSys ID. You can enter your details manually.'); return; }
            message(side, outlineFound ? `Reading details from the ${side} image…` : `Could not detect the full outline. Reading the original ${side} image…`);
            const ctx = result.cropped.getContext('2d', { willReadFrequently: true });
            const pixels = ctx.getImageData(0, 0, result.cropped.width, result.cropped.height);
            const hasQr = Boolean(jsQR(pixels.data, pixels.width, pixels.height, { inversionAttempts: 'attemptBoth' }));
            const worker = await createWorker('eng', 1, {
                workerPath: `${location.origin}${base}/worker.min.js`,
                corePath: `${location.origin}${base}/core`,
                langPath: `${location.origin}${base}/lang`,
                cacheMethod: 'none',
            });
            if (current !== item.serial) { await worker.terminate(); return; }
            item.worker = worker;
            let reading;
            try { reading = await readNationalId(worker, result.cropped, result.source, { side, outlineFound, isCurrent: () => current === item.serial }); }
            finally { if (item.worker === worker) item.worker = null; await worker.terminate(); result.cropped.width = 0; result.cropped.height = 0; }
            if (current !== item.serial) return;
            const fields = reading.values;
            const looksLikeBack = Boolean(fields.sex && hasQr && !fields.first_name && !fields.last_name);
            const looksLikeFront = Boolean(fields.first_name && fields.last_name && !hasQr && !fields.sex);
            if (side === 'front' && looksLikeBack) { message(side, 'This may be the back of the ID. Please add it under Back of ID.'); return; }
            if (side === 'back' && looksLikeFront) { message(side, 'This may be the front of the ID. Please add it under Front of ID.'); return; }
            const count = fieldState.apply(fields, allowed, fieldSnapshot);
            const outlineWarning = outlineFound ? '' : 'Could not detect all corners; text was read from the original image. ';
            const conflictWarning = reading.conflicts.length ? 'Some readings disagreed; enter those details manually. ' : '';
            if (side === 'back') {
                const check = hasQr ? 'QR code detected.' : 'QR code not detected.';
                message(side, `${outlineWarning}${conflictWarning}${check} ${count ? 'Sex read from the ID.' : 'Check or enter sex manually.'} ID authenticity has not been verified.`);
            } else {
                message(side, `${outlineWarning}${conflictWarning}${count ? `Read ${count} field${count === 1 ? '' : 's'}. Check and correct the details.` : 'Details could not be read; enter them manually or try a clearer image.'} ID authenticity has not been verified.`);
            }
        } catch (_) {
            if (current === item.serial) message(side, `The ${side} of the ID could not be scanned. Enter your details manually or try again. ID authenticity has not been verified.`);
        }
    });
}

