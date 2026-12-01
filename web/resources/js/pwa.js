(() => {
    const workerUrl = new URL(document.body.dataset.serviceWorkerUrl);
    const offlineUrl = new URL('offline.html', workerUrl);
    const privateWorkspace = document.body.classList.contains('workspace-page');

    function showOfflinePage() {
        if (navigator.serviceWorker?.controller) {
            window.location.replace(offlineUrl);
            return;
        }

        const message = document.createElement('h1');
        message.textContent = 'You’re offline. Reconnect to continue.';
        const help = document.createElement('p');
        help.textContent = 'Reconnect, then reload this page. No edits have been queued.';
        const main = document.createElement('main');
        main.append(message, help);
        document.body.replaceChildren(main);
        document.body.hidden = false;
    }

    window.addEventListener('offline', showOfflinePage);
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

    if (!('serviceWorker' in navigator) || !window.isSecureContext) return;
    if (!['http:', 'https:'].includes(window.location.protocol)) return;

    navigator.serviceWorker.register(workerUrl, {
        scope: new URL('./', workerUrl).pathname,
        updateViaCache: 'none',
    }).catch((error) => {
        console.warn('AssocMap offline support could not be registered.', error);
    });
})();
