export async function checkPhoto(file) {
    const mime = /\.png$/i.test(file.name) ? 'image/png' : /\.jpe?g$/i.test(file.name) ? 'image/jpeg' : null;
    if (!mime || mime !== file.type || file.size > 8388608) throw Error('Choose a JPG, JPEG or PNG up to 8 MB.');
    const bytes = new Uint8Array(await file.slice(0, 8).arrayBuffer());
    const magic = mime === 'image/png' ? [137, 80, 78, 71, 13, 10, 26, 10] : [255, 216, 255];
    if (!magic.every((byte, i) => bytes[i] === byte)) throw Error('Image content does not match its extension.');
    const image = new Image();
    image.src = URL.createObjectURL(file);
    try {
        await image.decode();
        if (image.naturalWidth * image.naturalHeight > 12000000) throw Error();
        return image;
    } catch {
        throw Error('Choose a readable photo up to 12 million pixels.');
    } finally {
        URL.revokeObjectURL(image.src);
    }
}

function upload(url, data, progress) {
    return new Promise((resolve, reject) => {
        const request = new XMLHttpRequest();
        request.open('POST', url);
        request.setRequestHeader('Accept', 'application/json');
        request.responseType = 'json';
        request.timeout = 120000;
        request.upload.onprogress = event => {
            if (event.lengthComputable) progress.value = event.loaded / event.total;
        };
        request.onload = () => {
            if (request.status >= 200 && request.status < 300 && request.response?.id) resolve();
            else reject(Error(request.response?.errors?.photo?.[0] || 'Upload failed. Check your access and file size.'));
        };
        request.ontimeout = request.onerror = () => reject(Error('Connection interrupted. Refresh to check before retrying.'));
        request.send(data);
    });
}

export function managePhotos(manager) {
    const form = manager.querySelector('[data-uploads]');
    if (!form) return;
    const panel = manager.querySelector('details');
    if (location.hash === '#project-photos') panel.open = true;
    form.querySelector('[data-choose]').addEventListener('click', () => form.querySelector('[multiple]').click());
    form.querySelector('[data-camera]').addEventListener('click', () => form.querySelector('[capture]').click());
    const counter = manager.querySelector('[data-count]');
    const list = manager.querySelector('[data-progress]');
    let count = Number(counter.dataset.count);
    let busy = false;

    async function submit(files, input) {
        if (busy || !files.length) return;
        const replace = input?.dataset.replace;
        if (replace && input.dataset.public === '1' && !window.confirm('Replace this public photo across all sites of this project?')) return;
        busy = true;
        const controls = [...manager.querySelectorAll('button, input[type=file]')];
        controls.forEach(control => { control.disabled = true; });
        list.replaceChildren();
        let saved = false;
        let failed = false;
        for (const file of files) {
            const row = document.createElement('p');
            list.append(row);
            row.textContent = file.name + ' ';
            try {
                if (!replace && count >= 10) throw Error('Limit reached. No additional photo uploaded.');
                const preview = await checkPhoto(file);
                preview.alt = '';
                const progress = document.createElement('progress');
                progress.setAttribute('aria-label', file.name);
                row.prepend(preview);
                row.append(progress);
                const data = new FormData(form);
                data.set('photo', file);
                if (replace && input.dataset.public === '1') data.set('confirm', '1');
                await upload(replace || form.action, data, progress);
                saved = true;
                progress.replaceWith('Saved');
                if (!replace) counter.textContent = ++count + '/10 photos uploaded';
            } catch (error) {
                failed = true;
                row.querySelector('progress')?.remove();
                row.append(error.message);
            }
        }
        if (saved && !failed) {
            history.replaceState(null, '', '#project-photos');
            return window.location.reload();
        }
        if (saved) {
            const refresh = document.createElement('a');
            refresh.href = location.href.split('#')[0];
            refresh.textContent = 'Refresh to view saved photos';
            list.append(refresh);
        }
        controls.forEach(control => { control.disabled = false; });
        form.querySelector('fieldset').disabled = count >= 10;
        busy = false;
    }
    manager.querySelectorAll('input[type=file]').forEach(input => {
        input.addEventListener('change', () => {
            submit([...input.files], input);
            input.value = '';
        });
    });
    form.addEventListener('dragover', event => event.preventDefault());
    form.addEventListener('drop', event => {
        event.preventDefault();
        if (count < 10) submit([...event.dataTransfer.files]);
    });
}
