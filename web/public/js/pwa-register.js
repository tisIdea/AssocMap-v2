// Registers the app service worker and handles updates.
(() => {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) return;

    let userAcceptedUpdate = false;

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

    navigator.serviceWorker.addEventListener('controllerchange', () => {
        // Do not reload after the first install or while someone is filling out a form.
        if (userAcceptedUpdate) window.location.reload();
    });

    window.addEventListener('load', async () => {
        try {
            const registration = await navigator.serviceWorker.register('/sw.js', { updateViaCache: 'none' });
            watchForUpdate(registration);
        } catch (error) {
            console.warn('AssocMap PWA registration failed:', error);
        }
    });
})();
