// Registers the app service worker and handles updates.
(() => {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) return;

    let userAcceptedUpdate = false;
    let hasSeenController = Boolean(navigator.serviceWorker.controller);

    function showUpdateNotice(waitingWorker) {
        if (document.querySelector('.pwa-update-notice')) return;

        const notice = document.createElement('aside');
        notice.className = 'pwa-update-notice';
        notice.setAttribute('role', 'status');

        const message = document.createElement('p');
        message.textContent = 'A new AssocMap version is ready. Save your work before reloading.';

        const reloadButton = document.createElement('button');
        reloadButton.type = 'button';
        reloadButton.textContent = 'Reload now';
        reloadButton.addEventListener('click', () => {
            userAcceptedUpdate = true;
            waitingWorker.postMessage({ type: 'SKIP_WAITING' });
        });

        notice.append(message, reloadButton);
        document.body.append(notice);
    }

    function watchForUpdate(registration) {
        if (registration.waiting && navigator.serviceWorker.controller) {
            showUpdateNotice(registration.waiting);
        }

        registration.addEventListener('updatefound', () => {
            const installingWorker = registration.installing;
            if (!installingWorker) return;

            installingWorker.addEventListener('statechange', () => {
                if (installingWorker.state === 'installed' && navigator.serviceWorker.controller) {
                    showUpdateNotice(installingWorker);
                }
            });
        });
    }

    function showActivatedNotice() {
        // Replace a stale waiting-worker prompt if a different tab activated it.
        document.querySelector('.pwa-update-notice')?.remove();

        const notice = document.createElement('aside');
        notice.className = 'pwa-update-notice';
        notice.setAttribute('role', 'status');

        const message = document.createElement('p');
        message.textContent = 'A new AssocMap version is available. Save your work before reloading.';

        const reloadButton = document.createElement('button');
        reloadButton.type = 'button';
        reloadButton.textContent = 'Reload now';
        reloadButton.addEventListener('click', () => window.location.reload());
        notice.append(message, reloadButton);
        document.body.append(notice);
    }

    navigator.serviceWorker.addEventListener('controllerchange', () => {
        // Do not reload after the first install or while someone is filling out a form.
        if (userAcceptedUpdate) window.location.reload();
        else if (hasSeenController) showActivatedNotice();
        hasSeenController = true;
    });

    let registration;
    let registering = false;
    let lastCheck = 0;

    async function registerWorker() {
        if (registration || registering) return;
        registering = true;
        try {
            registration = await navigator.serviceWorker.register('/service-worker.js', { updateViaCache: 'none' });
            watchForUpdate(registration);
            lastCheck = Date.now();
        } catch (error) {
            console.warn('AssocMap PWA registration failed:', error);
        } finally {
            registering = false;
        }
    }

    // A failed offline registration is retried when the device reconnects.
    function checkForUpdates() {
        if (navigator.onLine === false) return;
        if (!registration) {
            void registerWorker();
            return;
        }
        if (Date.now() - lastCheck < 60000) return;
        lastCheck = Date.now();
        registration.update().catch(() => {});
    }

    window.addEventListener('load', registerWorker);
    window.addEventListener('online', checkForUpdates);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') checkForUpdates();
    });
    window.setInterval(() => {
        if (document.visibilityState === 'visible') checkForUpdates();
    }, 60000);
})();
