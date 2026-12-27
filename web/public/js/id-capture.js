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
        'PhilSys ID': { title: 'National ID', front: 'Front of ID', back: 'Back of ID (optional)', twoSides: true, art: 'national' },
        'ePhilID': { title: 'National ID', front: 'National ID', back: '', twoSides: false, art: 'national' },
        'Philippine passport': { title: 'Passport', front: 'Passport data page', back: '', twoSides: false, art: 'passport' },
        "Driver's license": { title: "Driver's license", front: 'Front of ID', back: 'Back of ID (optional)', twoSides: true, art: 'license' },
        'UMID': { title: 'UMID', front: 'Front of ID', back: '', twoSides: false, art: 'umid' },
        "Voter's ID": { title: "Voter's ID", front: 'Front of ID', back: '', twoSides: false, art: 'voter' },
        'Other accepted government ID': { title: 'Government ID', front: 'Photo side of ID', back: '', twoSides: false },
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
    window.AssocMapIdCapture = { image: side => imageFiles[side], isReading: () => Object.values(sideState).includes('pending') };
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
        updateSideLabels();
    }
    function updateSideLabels() {
        const label = sideLabel(side);
        prompt.textContent = label ? `Add ${label.charAt(0).toLowerCase() + label.slice(1)}` : 'Add your ID image';
        previewLabel.textContent = label ? `${label} preview` : 'ID preview';
    }
    function sideLabel(target) {
        return target === 'back' ? profile?.back : profile?.front;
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
        summary.textContent = profile?.twoSides ? `Front: ${images.front ? 'added' : 'not added'} · Back: ${images.back ? 'added' : 'not added'}` : `${profile?.front || 'Image'}: ${images.front ? 'added' : 'not added'}`;
        renderVisual();
    }
    function clearSide(target) {
        sideState[target] = '';
        window.dispatchEvent(new CustomEvent('id-capture-clear', { detail: { side: target } }));
        if (images[target]) URL.revokeObjectURL(images[target]);
        images[target] = null;
        imageFiles[target] = null;
        if (target === side) {
            preview.removeAttribute('src');
            preview.hidden = true;
            remove.hidden = true;
            input.value = '';
        }
        updateSummary();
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
        const label = sideLabel(target);
        status.textContent = images[target] ? `${label || 'ID image'} selected.` : '';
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
        status.textContent = `Checking the ${target} image…`;
        window.dispatchEvent(new CustomEvent('id-capture-image', { detail: { blob, side: target } }));
        // The processor reports pending synchronously, before it decodes the image.
        if (!sideState[target]) {
            sideState[target] = 'warning';
            status.dataset.state = 'warning';
            status.textContent = 'Scanning is unavailable. Enter your details manually.';
            if (target === 'front') {
                root.dataset.idTypeCheck = 'unknown';
                window.dispatchEvent(new CustomEvent('id-front-scan-complete'));
            }
            updateSummary();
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
        const hasDimensions = video.videoWidth && video.videoHeight;
        if (!stream || !hasDimensions) { status.textContent = 'The camera is still starting. Please try again.'; return; }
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
        const validSize = file.size <= 5 * 1024 * 1024 && file.size !== 0;
        if (!['image/jpeg', 'image/png'].includes(file.type) || !validSize) { clearSide(side); status.hidden = false; status.textContent = 'Choose a JPG or PNG image up to 5 MB.'; return; }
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
        sideSelector.hidden = !profile.twoSides;
        root.querySelector('[data-id-side-label="front"]').textContent = profile.front;
        root.querySelector('[data-id-side-label="back"]').textContent = profile.back;
        art.dataset.idArt = profile.art || 'card';
        artTitle.textContent = profile.title;
        setSide('front');
        updateSummary();
    });
    document.querySelectorAll('[data-next-step]').forEach(button => button.addEventListener('click', () => { if (button.dataset.nextStep !== '1') stopCamera(); }));
    window.addEventListener('pagehide', () => { stopCamera(); clearSide('front'); clearSide('back'); });
})();
