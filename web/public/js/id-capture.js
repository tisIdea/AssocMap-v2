// Keep each ID side in browser memory while the application is open.
(() => {
    const root = document.querySelector('[data-id-capture]');
    if (!root) return;
    const input = root.querySelector('#applicant-id');
    const preview = root.querySelector('[data-id-preview]');
    const status = root.querySelector('[data-id-status]');
    const summary = root.querySelector('[data-id-side-summary]');
    const buttons = [...root.querySelectorAll('[data-id-side-button]')];
    const sideSelector = root.querySelector('[data-id-side-selector]');
    const empty = root.querySelector('[data-id-empty]');
    const previewPanel = root.querySelector('[data-id-preview-panel]');
    const prompt = root.querySelector('[data-id-prompt]');
    const previewLabel = root.querySelector('[data-id-preview-label]');
    const cameraLabel = root.querySelector('[data-id-camera-label]');
    const fileLabel = root.querySelector('[data-id-file-label]');
    const art = root.querySelector('[data-id-art]');
    const artTitle = root.querySelector('[data-id-art-title]');
    const hint = document.querySelector('[data-id-type-hint]');
    const actions = root.querySelector('[data-id-actions]');
    const emptyActions = root.querySelector('[data-id-empty-actions]');
    const previewActions = root.querySelector('[data-id-preview-actions]');
    // These image choices reflect this application's capture design, not an agency requirement.
    const profiles = {
        'PhilSys ID': { title: 'National ID', front: 'Front of ID', art: 'national' },
        'ePhilID': { title: 'National ID', front: 'National ID', art: 'national' },
        'Philippine passport': { title: 'Passport', front: 'Passport data page', art: 'passport' },
        "Driver's license": { title: "Driver's license", front: 'Front of ID', art: 'license' },
        'UMID': { title: 'UMID', front: 'Front of ID', art: 'umid' },
        "Voter's ID": { title: "Voter's ID", front: 'Front of ID', art: 'voter' },
        'Other accepted government ID': { title: 'Government ID', front: 'Photo side of ID' },
    };
    let profile = null;
    const panel = root.querySelector('[data-id-camera-panel]');
    const video = root.querySelector('[data-id-video]');
    const open = root.querySelector('[data-id-camera-open]');
    const snapshot = root.querySelector('[data-id-snapshot]');
    const cancel = root.querySelector('[data-id-camera-cancel]');
    const remove = root.querySelector('[data-clear-id]');
    const type = document.querySelector('[data-id-type]');
    const images = { front: null, back: null };
    const imageFiles = { front: null, back: null };
    const requiresBack = () => type?.selectedOptions[0]?.dataset.requiresBack === 'true';
    function missingRequiredSide() {
        if (!imageFiles.front) return 'front';
        if (requiresBack() && !imageFiles.back) return 'back';
        return null;
    }
    window.AssocMapIdCapture = { image: side => imageFiles[side], missingRequiredSide };
    const sideState = { front: '', back: '' };
    let side = 'front';
    let stream = null;
    let cameraRequest = 0;

    function renderVisual() {
        const hasImage = Boolean(images[side]);
        const cameraOpen = !panel.hidden;
        empty.hidden = cameraOpen || hasImage;
        previewPanel.hidden = cameraOpen || !hasImage;
        (hasImage ? previewActions : emptyActions).append(actions);
        cameraLabel.textContent = hasImage ? 'Retake with camera' : 'Use camera';
        fileLabel.textContent = hasImage ? 'Choose another image' : 'Choose image';
        const label = side === 'back' ? 'Back of ID' : profile?.front;
        prompt.textContent = label ? `Add ${label.charAt(0).toLowerCase() + label.slice(1)}` : 'Add your ID image';
        previewLabel.textContent = label ? `${label} preview` : 'ID preview';
    }
    function stopCamera() {
        window.dispatchEvent(new Event('id-camera-stop'));
        cameraRequest++;
        if (stream) stream.getTracks().forEach(track => track.stop());
        stream = null;
        video.srcObject = null;
        panel.hidden = true;
        open.hidden = false;
        renderVisual();
    }
    function updateSummary() {
        const first = root.querySelector('[data-id-side-state="front"]');
        const second = root.querySelector('[data-id-side-state="back"]');
        const badge = target => !images[target] ? 'Not added' : sideState[target] === 'warning' ? 'Check photo' : sideState[target] === 'pending' ? 'Checking' : 'Added';
        first.textContent = badge('front');
        second.textContent = badge('back');
        first.dataset.state = sideState.front;
        second.dataset.state = sideState.back;
        summary.textContent = requiresBack() ? `Front: ${images.front ? 'added' : 'not added'} · Back: ${images.back ? 'added' : 'not added'}` : `${profile?.front || 'Image'}: ${images.front ? 'added' : 'not added'}`;
        renderVisual();
    }
    function clearSide(target) {
        const scansToClear = requiresBack() && !missingRequiredSide() ? ['front', 'back'] : [target];
        if (images[target]) URL.revokeObjectURL(images[target]);
        images[target] = null;
        imageFiles[target] = null;
        if (target === side) {
            preview.removeAttribute('src');
            preview.hidden = true;
            remove.hidden = true;
            input.value = '';
        }
        for (const scanSide of scansToClear) {
            sideState[scanSide] = '';
            window.dispatchEvent(new CustomEvent('id-capture-clear', { detail: { side: scanSide } }));
        }
        updateSummary();
    }
    function scanPrompt(missing) {
        return `Add the ${missing} of your ID so we can read your details.`;
    }
    function setSide(target) {
        stopCamera();
        side = target;
        root.dataset.idSide = target;
        art.dataset.idFace = target;
        buttons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.idSideButton === target)));
        input.value = '';
        if (images[target]) { preview.src = images[target]; preview.hidden = false; remove.hidden = false; }
        else { preview.removeAttribute('src'); preview.hidden = true; remove.hidden = true; }
        const label = target === 'back' ? 'Back of ID' : profile?.front;
        const missing = missingRequiredSide();
        status.textContent = images[target]
            ? (missing ? scanPrompt(missing) : `${label || 'ID image'} selected.`)
            : '';
        status.hidden = !images[target];
        renderVisual();
        window.dispatchEvent(new CustomEvent('id-side-change', { detail: { side: target } }));
    }
    function showImage(blob) {
        const target = side;
        clearSide(target);
        images[target] = URL.createObjectURL(blob);
        imageFiles[target] = blob;
        preview.src = images[target];
        preview.hidden = false;
        remove.hidden = false;
        updateSummary();
        status.hidden = false;
        const missing = missingRequiredSide();
        if (missing) {
            status.textContent = scanPrompt(missing);
            return;
        }
        for (const scanSide of requiresBack() ? ['front', 'back'] : ['front']) {
            window.dispatchEvent(new CustomEvent('id-capture-image', {
                detail: { blob: imageFiles[scanSide], side: scanSide },
            }));
        }
    }
    window.addEventListener('id-processing-result', event => {
        const { side: target, state } = event.detail;
        if (images[target]) { sideState[target] = state; updateSummary(); }
    });
    buttons.forEach(button => button.addEventListener('click', () => setSide(button.dataset.idSideButton)));
    preview.addEventListener('error', () => {
        clearSide(side);
        status.hidden = false;
        status.textContent = 'This image could not be opened. Please choose another JPG or PNG.';
    });
    open.addEventListener('click', async () => {
        stopCamera();
        status.hidden = false;
        if (!navigator.mediaDevices?.getUserMedia) { status.textContent = 'Camera access is unavailable. Choose an image instead.'; return; }
        const request = cameraRequest;
        open.disabled = true;
        status.textContent = 'Opening camera…';
        try {
            const acquired = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
            if (request !== cameraRequest) { acquired.getTracks().forEach(track => track.stop()); return; }
            stream = acquired;
            video.srcObject = stream;
            panel.hidden = false;
            open.hidden = true;
            renderVisual();
            status.textContent = `Position the ${side} of your ID inside the guide, then take a photo.`;
            window.dispatchEvent(new CustomEvent('id-camera-start', { detail: { video, side } }));
        } catch (error) {
            if (request !== cameraRequest) return;
            status.textContent = error.name === 'NotAllowedError' ? 'Camera permission was denied. Allow access in your browser or choose an image.' : 'The camera could not be opened. Choose an image or try again.';
        } finally { open.disabled = false; }
    });
    snapshot.addEventListener('click', () => {
        if (!stream || !video.videoWidth || !video.videoHeight) { status.textContent = 'The camera is still starting. Please try again.'; return; }
        const request = cameraRequest;
        const canvas = document.createElement('canvas');
        const scale = Math.min(1, 1920 / Math.max(video.videoWidth, video.videoHeight));
        canvas.width = Math.round(video.videoWidth * scale); canvas.height = Math.round(video.videoHeight * scale);
        const context = canvas.getContext('2d');
        if (!context) { status.textContent = 'The photo could not be captured. Choose an image instead.'; return; }
        context.drawImage(video, 0, 0, canvas.width, canvas.height);
        snapshot.disabled = true;
        canvas.toBlob(blob => {
            snapshot.disabled = false;
            if (request !== cameraRequest) return;
            if (!blob) { status.textContent = 'The photo could not be captured. Please try again.'; return; }
            stopCamera(); showImage(blob);
        }, 'image/jpeg', 0.9);
    });
    cancel.addEventListener('click', () => { stopCamera(); status.textContent = images[side] ? `${side === 'front' ? 'Front' : 'Back'} image selected.` : `Add the ${side} of your ID.`; });
    input.addEventListener('click', stopCamera);
    input.addEventListener('change', () => {
        const file = input.files[0];
        if (!file) return;
        if (!['image/jpeg', 'image/png'].includes(file.type) || file.size > 5 * 1024 * 1024 || file.size === 0) { clearSide(side); status.hidden = false; status.textContent = 'Choose a JPG or PNG image up to 5 MB.'; return; }
        showImage(file);
    });
    remove.addEventListener('click', () => { stopCamera(); clearSide(side); status.hidden = false; status.textContent = `${side === 'front' ? 'Front' : 'Back'} image removed.`; });
    type?.addEventListener('change', () => {
        stopCamera();
        clearSide('front');
        clearSide('back');
        profile = profiles[type.value] || null;
        root.hidden = !profile;
        hint.hidden = Boolean(profile);
        if (!profile) return;
        sideSelector.hidden = !requiresBack();
        root.querySelector('[data-id-side-label="front"]').textContent = profile.front;
        art.dataset.idArt = profile.art || 'card';
        artTitle.textContent = profile.title;
        setSide('front');
        updateSummary();
    });
    document.querySelectorAll('[data-next-step]').forEach(button => button.addEventListener('click', () => { if (button.dataset.nextStep !== '1') stopCamera(); }));
    window.addEventListener('pagehide', () => { stopCamera(); clearSide('front'); clearSide('back'); });
})();
