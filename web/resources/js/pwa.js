(() => {
    const workerUrl = new URL(document.body.dataset.serviceWorkerUrl);
    const offlineUrl = new URL('offline.html', workerUrl);
    const privateWorkspace = document.body.classList.contains('workspace-page');

    function showOfflinePage() {
        // An open training drawer shields its contents and retains its pending request in memory.
        if (document.querySelector('dialog[data-training-offline-dialog][open]')) return;

        if (navigator.serviceWorker?.controller) {
            window.location.replace(offlineUrl);
            return;
        }

        const message = document.createElement('h1');
        message.textContent = 'You’re offline. Reconnect to continue.';
        const help = document.createElement('p');
        help.textContent = 'Reconnect to open your workspace. No edits have been queued.';
        const retry = document.createElement('a');
        retry.href = new URL('login', workerUrl);
        retry.textContent = 'Retry connection';
        const main = document.createElement('main');
        main.append(message, help, retry);
        document.body.replaceChildren(main);
        document.body.hidden = false;
    }

    window.addEventListener('offline', showOfflinePage);
    window.addEventListener('submit', (event) => {
        if (navigator.onLine !== false) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        showOfflinePage();
    }, { capture: true });
    window.addEventListener('pagehide', () => {
        if (privateWorkspace) document.body.hidden = true;
    });
    window.addEventListener('pageshow', (event) => {
        if (!navigator.onLine) {
            showOfflinePage();
            return;
        }
        if (privateWorkspace && event.persisted) window.location.reload();
    });

    function watchForUpdate(registration) {
        function offerReload() {
            if (!navigator.serviceWorker.controller || document.querySelector('.pwa-update-notice')) return;

            const notice = document.createElement('aside');
            notice.className = 'pwa-update-notice';
            notice.setAttribute('role', 'status');

            const message = document.createElement('p');
            message.textContent = 'A new AssocMap version is ready. Save your work before reloading.';

            const reload = document.createElement('button');
            reload.type = 'button';
            reload.textContent = 'Reload now';
            let activationRequested = false;
            let activationTimer;

            // Another tab may activate the update; never reload this page until the user agrees.
            navigator.serviceWorker.addEventListener('controllerchange', () => {
                if (!activationRequested) return;
                clearTimeout(activationTimer);
                window.location.reload();
            });

            reload.addEventListener('click', () => {
                const worker = registration.waiting;
                if (!worker) {
                    window.location.reload();
                    return;
                }

                activationRequested = true;
                reload.disabled = true;
                message.textContent = 'Preparing the update...';

                const allowRetry = () => {
                    activationRequested = false;
                    reload.disabled = false;
                    message.textContent = 'The update is taking longer than expected. Please try again.';
                };

                // Activation can fail or stall; keep the button usable instead of trapping the user.
                activationTimer = setTimeout(allowRetry, 8000);
                try {
                    worker.postMessage({ type: 'SKIP_WAITING' });
                } catch {
                    clearTimeout(activationTimer);
                    allowRetry();
                }
            });

            notice.append(message, reload);
            document.body.append(notice);
        }

        if (registration.waiting) offerReload();
        registration.addEventListener('updatefound', () => {
            const worker = registration.installing;
            worker?.addEventListener('statechange', () => {
                if (worker.state === 'installed') offerReload();
            });
        });
    }

    if (!('serviceWorker' in navigator) || !window.isSecureContext) return;
    if (!['http:', 'https:'].includes(window.location.protocol)) return;

    navigator.serviceWorker.register(workerUrl, {
        scope: new URL('./', workerUrl).pathname,
        updateViaCache: 'none',
    }).then(watchForUpdate).catch((error) => {
        console.warn('AssocMap offline support could not be registered.', error);
    });
})();
