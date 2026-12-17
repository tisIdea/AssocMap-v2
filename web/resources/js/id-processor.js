import { createWorker } from 'tesseract.js';
import { readNationalId } from './id-ocr';
import { createLiveScanner } from './id-live';
import { findCard, levelCardBounds } from './id-detection';
import { createIdFieldState } from './id-field-state';
import { inspectIdType, compareIdType, idTypeNames } from './id-type';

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
    const fieldNames = side => side === 'back' ? (type.value === 'PhilSys ID' ? ['sex'] : []) : type.value === 'PhilSys ID' ? frontFields : [...frontFields, 'sex'];

    function clearFields(side) {
        fieldState.clear(fieldNames(side));
    }
    function message(side, text) {
        const kind = /could not|couldn.t|not detected|may be the|unavailable|readings disagreed|does not match/i.test(text) ? 'warning' : /detecting|reading|checking/i.test(text) ? 'pending' : 'ready';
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
        if (side === 'front') root.dataset.idTypeCheck = '';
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
            const cv = await window.cv;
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
        const bounds = levelCardBounds(card.points, source.width, source.height);
        if (bounds) {
            const cropped = document.createElement('canvas');
            cropped.width = 1800; cropped.height = 1134;
            cropped.getContext('2d').drawImage(source, bounds.x, bounds.y, bounds.width, bounds.height, 0, 0, cropped.width, cropped.height);
            return { source, cropped, corners: card.points, estimated: card.estimated };
        }
        const [tl, tr, br, bl] = card.points;
        const mat = cv.imread(source);
        const sourcePoints = cv.matFromArray(4, 1, cv.CV_32FC2, [tl.x,tl.y,tr.x,tr.y,bl.x,bl.y,br.x,br.y]);
        const targetPoints = cv.matFromArray(4, 1, cv.CV_32FC2, [0,0,1800,0,0,1134,1800,1134]);
        const transform = cv.getPerspectiveTransform(sourcePoints, targetPoints);
        const warped = new cv.Mat();
        try {
            cv.warpPerspective(mat, warped, transform, new cv.Size(1800, 1134));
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
    function scanRequest(side) {
        const item = state[side];
        const serial = ++item.serial;
        if (side === 'front') root.dataset.idTypeCheck = 'pending';
        clearFields(side);
        const allowed = fieldNames(side);
        return { allowed, fieldSnapshot: fieldState.snapshot(allowed), isCurrent: () => serial === item.serial };
    }

    async function prepareCard(source, side, isCurrent) {
        let result = null;
        let scannerUnavailable = false;
        try {
            const { cv, tool } = await scanner();
            if (!isCurrent()) return null;
            result = detect(source, cv, tool);
        } catch {
            // The original image can still be read when the outline scanner is unavailable.
            scannerUnavailable = true;
        }
        if (!isCurrent()) return null;
        const outlineFound = Boolean(result);
        if (!result) {
            const cropped = document.createElement('canvas');
            const scale = Math.max(1, 1800 / Math.max(source.width, source.height));
            cropped.width = Math.round(source.width * scale);
            cropped.height = Math.round(source.height * scale);
            cropped.getContext('2d').drawImage(source, 0, 0, cropped.width, cropped.height);
            result = { source, cropped };
        }
        if (outlineFound && root.dataset.idSide === side) drawOutline(result);
        return { result, outlineFound, scannerUnavailable };
    }

    async function readCard(side, { result, outlineFound, scannerUnavailable }, isCurrent) {
        message(side, outlineFound ? `Reading details from the ${side} image…` : scannerUnavailable ? `Card outline detection is unavailable. Reading the original ${side} image…` : `Could not detect the full outline. Reading the original ${side} image…`);
        const worker = await createWorker('eng', 1, {
            workerPath: `${location.origin}${base}/worker.min.js`,
            corePath: `${location.origin}${base}/core`,
            langPath: `${location.origin}${base}/lang`,
            cacheMethod: 'none',
        });
        if (!isCurrent()) { await worker.terminate(); return null; }
        state[side].worker = worker;
        try {
            const inspection = side === 'front' ? await checkFrontId(worker, result.cropped, isCurrent) : {};
            if (!inspection) return null;
            const { firstReading, classification } = inspection;
            return await readNationalId(worker, result.cropped, outlineFound ? result.source : result.cropped, { side, type: type.value, outlineFound, firstReading, allowSpatial: classification === 'match', isCurrent });
        } finally {
            if (state[side].worker === worker) state[side].worker = null;
            await worker.terminate();
            result.cropped.width = 0;
            result.cropped.height = 0;
        }
    }

    async function checkFrontId(worker, image, isCurrent) {
        message('front', 'Checking the ID type and reading details?');
        const { firstReading, detected } = await inspectIdType(worker, image, isCurrent);
        if (!isCurrent()) return null;
        const classification = compareIdType(type.value, detected);
        root.dataset.idTypeCheck = classification;
        if (classification !== 'mismatch') return { firstReading, classification };
        message('front', `The ID does not match your selection. This looks like a ${idTypeNames[detected]}. Please select the matching ID type or upload a different ID.`);
        return null;
    }

    function applyReading(side, reading, { outlineFound, scannerUnavailable }, { allowed, fieldSnapshot, isCurrent }) {
        if (!reading || !isCurrent()) return;
        const count = fieldState.apply(reading.values, allowed, fieldSnapshot);
        const feedback = readingFeedback(side, count, reading.conflicts, { outlineFound, scannerUnavailable });
        if (side === 'front') window.dispatchEvent(new CustomEvent('id-front-scan-complete'));
        message(side, feedback);
    }

    function readingFeedback(side, count, conflicts, { outlineFound, scannerUnavailable }) {
        const outlineWarning = outlineFound ? '' : scannerUnavailable ? 'Card outline detection was unavailable; text was read from the original image. ' : 'Could not detect all corners; text was read from the original image. ';
        const conflictWarning = conflicts.length ? 'Some readings disagreed. ' : '';
        const typeWarning = side === 'front' && root.dataset.idTypeCheck === 'unknown' ? 'Could not identify the ID type. Check your selection or try a clearer image. ' : '';
        const result = count ? `Read ${count} field${count === 1 ? '' : 's'}. Check and correct the details.` : 'Details could not be read. Try a clearer image and check the details.';
        return `${typeWarning}${outlineWarning}${conflictWarning}${result}`;
    }

    function canReadSide(side, allowed) {
        if (!['PhilSys ID', 'ePhilID', "Driver's license", "Voter's ID"].includes(type.value)) {
            message(side, 'Image added. Check your details before continuing.');
            return false;
        }
        if (allowed.length) return true;
        message(side, 'Back image added. Details are read from the front of this ID.');
        return false;
    }

    function scanningFailed(side, imageLoaded) {
        if (side === 'front') {
            root.dataset.idTypeCheck = 'unknown';
            if (imageLoaded) window.dispatchEvent(new CustomEvent('id-front-scan-complete'));
        }
        message(side, imageLoaded
            ? 'The scan could not read your ID. Check that the image is clear and enter your details yourself.'
            : `The ${side} of the ID could not be scanned. Add a clearer JPG or PNG.`);
    }

    window.addEventListener('id-capture-image', async event => {
        const side = event.detail.side;
        const request = scanRequest(side);
        let imageLoaded = false;
        try {
            message(side, `Detecting the ${side} image corners…`);
            const image = await loadImage(event.detail.blob);
            if (!request.isCurrent()) return;
            imageLoaded = true;
            const source = imageCanvas(image);
            const prepared = await prepareCard(source, side, request.isCurrent);
            if (!prepared || !request.isCurrent()) return;
            if (!canReadSide(side, request.allowed)) return;
            const reading = await readCard(side, prepared, request.isCurrent);
            applyReading(side, reading, prepared, request);
        } catch (_) {
            if (request.isCurrent()) scanningFailed(side, imageLoaded);
        }
    });
}

