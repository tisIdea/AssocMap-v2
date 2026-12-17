(() => {
    // Keep the decorative gear still for users who prefer reduced motion.
    function animateGear() {
        if (typeof window === 'undefined' || !window.matchMedia) return;
        const gear = document.querySelector('.offline-gear');
        if (!gear?.animate) return;

        const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
        let animation;
        const updateMotion = () => {
            animation?.cancel();
            animation = undefined;
            if (!motion.matches) {
                animation = gear.animate(
                    [{ transform: 'rotate(0deg)' }, { transform: 'rotate(360deg)' }],
                    { duration: 6000, iterations: Infinity, easing: 'linear' },
                );
            }
        };
        motion.addEventListener('change', updateMotion);
        updateMotion();
    }

    animateGear();

    const copyError = document.getElementById('offline-copy-error');
    const errorText = document.getElementById('offline-error-text');
    const copyStatus = document.getElementById('offline-copy-status');
    if (copyError && errorText && copyStatus) {
        copyError.hidden = false;
        copyError.addEventListener('click', async () => {
            copyStatus.textContent = '';
            const text = ['h2', '.offline-debug-message', '.offline-debug-location', 'h3', 'pre']
                .map(selector => errorText.querySelector(selector).textContent).join('\n\n');
            try {
                await navigator.clipboard.writeText(text);
                copyStatus.textContent = 'Error details copied.';
            } catch {
                // Select the whole diagnostic so it can still be copied using the browser.
                const selection = window.getSelection();
                if (selection) {
                    const range = document.createRange();
                    range.selectNodeContents(errorText);
                    selection.removeAllRanges();
                    selection.addRange(range);
                }
                copyStatus.textContent = selection
                    ? 'Clipboard unavailable. Error details selected for manual copying.'
                    : 'Clipboard unavailable. Select and copy the error details manually.';
            }
        });
    }

    const title = document.getElementById('offline-title');
    const description = document.getElementById('offline-description');
    const status = document.getElementById('offline-status');
    const retry = document.getElementById('offline-retry');
    const continueLink = document.getElementById('offline-continue');

    retry.hidden = false;
    retry.addEventListener('click', async () => {
        retry.disabled = true;
        status.textContent = 'Checking your connection…';
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 8000);

        try {
            const response = await fetch(new URL('connection-status', document.baseURI), {
                cache: 'no-store',
                credentials: 'omit',
                redirect: 'error',
                signal: controller.signal,
            });
            const canReadResponse = !response.redirected && response.type !== 'opaque';
            if (!response.ok || !canReadResponse) throw new Error('Unavailable');
            const result = await response.json();
            if (result.available !== true) throw new Error('Unavailable');

            // A database health check cannot confirm an unrelated server error is fixed.
            if (document.body.dataset.failureType === 'server') {
                title.textContent = 'Connection check complete.';
                document.title = 'Connection check complete · AssocMap';
                description.textContent = 'AssocMap is reachable, but the earlier problem may still need attention.';
                status.textContent = 'You can try opening AssocMap again.';
            } else {
                title.textContent = 'Your connection has been restored.';
                document.title = 'Connection restored · AssocMap';
                description.textContent = 'AssocMap is available again. You can continue when you’re ready.';
                status.textContent = 'Connection restored.';
            }
            retry.hidden = true;
            continueLink.hidden = false;
            continueLink.focus();
        } catch {
            status.textContent = 'AssocMap is still unavailable. Check your connection and try again.';
            retry.disabled = false;
        } finally {
            clearTimeout(timeout);
        }
    });
})();
