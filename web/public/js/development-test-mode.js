// The local-only switch also enables a server-side, read-only preview session.
(() => {
    // Keep the existing session keys so current testers retain their settings.
    const modeStorageKey = 'assocmap-local-test-mode';
    // The setting is shared by pages in this tab and resets when the tab closes.
    let active = false;
    let savedActive = false;
    try { savedActive = sessionStorage.getItem(modeStorageKey) === 'on'; } catch (_) { /* Storage may be unavailable. */ }
    const button = document.querySelector('[data-development-test-mode]');
    const label = button?.querySelector('[data-development-test-label]');
    // Keep the visible label and accessible pressed state in sync.
    const render = () => {
        if (!button || !label) return;
        button.setAttribute('aria-pressed', String(active));
        label.textContent = `Development testing: ${active ? 'On' : 'Off'}`;
    };
    const panel = document.querySelector('.development-test-panel');
    const move = document.querySelector('[data-development-test-move]');
    // Remember the draggable position in this browser tab only.
    const positionKey = 'assocmap-local-test-position';
    // Keep the control within the visible screen, including after a resize.
    const clamp = (value, maximum) => Math.max(0, Math.min(value, Math.max(0, maximum)));
    function position(x, y, save = false) {
        if (!panel) return;
        const left = clamp(x, window.innerWidth - panel.offsetWidth);
        const top = clamp(y, window.innerHeight - panel.offsetHeight);
        Object.assign(panel.style, { left: `${left}px`, top: `${top}px`, right: 'auto', bottom: 'auto' });
        if (save) {
            try { sessionStorage.setItem(positionKey, JSON.stringify({ left, top })); } catch (_) { /* Use the current position. */ }
        }
    }
    // Restore a saved position only when both coordinates are valid numbers.
    try {
        const saved = JSON.parse(sessionStorage.getItem(positionKey));
        if (saved && Number.isFinite(saved.left) && Number.isFinite(saved.top)) position(saved.left, saved.top);
    } catch (_) { /* Use the default position. */ }
    // The separate handle supports mouse, touch, and arrow-key movement.
    let drag = null;
    // Capture the pointer so dragging continues if it leaves the handle.
    move?.addEventListener('pointerdown', event => {
        if (event.button !== 0) return;
        const rect = panel.getBoundingClientRect();
        drag = { id: event.pointerId, x: event.clientX - rect.left, y: event.clientY - rect.top };
        move.setPointerCapture(event.pointerId);
        event.preventDefault();
    });
    move?.addEventListener('pointermove', event => {
        if (drag?.id !== event.pointerId) return;
        position(event.clientX - drag.x, event.clientY - drag.y);
    });
    // Save the final position when dragging ends or is interrupted.
    const endDrag = event => {
        if (drag?.id !== event.pointerId) return;
        const rect = panel.getBoundingClientRect();
        position(rect.left, rect.top, true);
        drag = null;
    };
    move?.addEventListener('pointerup', endDrag);
    move?.addEventListener('pointercancel', endDrag);
    move?.addEventListener('keydown', event => {
        const offsets = { ArrowLeft: [-20, 0], ArrowRight: [20, 0], ArrowUp: [0, -20], ArrowDown: [0, 20] };
        const offset = offsets[event.key];
        if (!offset) return;
        event.preventDefault();
        const rect = panel.getBoundingClientRect();
        position(rect.left + offset[0], rect.top + offset[1], true);
    });
    window.addEventListener('resize', () => {
        if (!panel || !panel.style.left) return;
        const rect = panel.getBoundingClientRect();
        position(rect.left, rect.top, true);
    });
    // Pages read the current value here, then listen for the change event below.
    window.AssocMapDevelopmentTesting = { enabled: () => active };
    const url = document.querySelector('meta[name="development-testing-url"]')?.content;
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    function rememberMode(enabled) {
        try { sessionStorage.setItem(modeStorageKey, enabled ? 'on' : 'off'); } catch { /* Storage may be unavailable. */ }
    }

    function clearPreview() {
        try { window.AssocMapDevelopmentApplicationPreview?.clear(); } catch { /* Storage may be unavailable. */ }
    }

    async function setActive(enabled) {
        if (!button) return;
        if (!url || !token) return;
        button.disabled = true;
        try {
            const response = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({enabled}) });
            if (!response.ok) throw new Error('Development testing is available only on this computer.');
            active = enabled;
            rememberMode(active);
            if (!active) {
                clearPreview();
            }
            button.title = '';
        } catch (_) {
            active = false;
            rememberMode(false);
            button.title = 'Development testing could not be enabled. Open the application on this computer and try again.';
        } finally {
            button.disabled = false;
            render();
            window.dispatchEvent(new CustomEvent('assocmap-development-testing-change', { detail: { enabled: active } }));
        }
    }
    render();
    void setActive(savedActive);
    button?.addEventListener('click', () => setActive(!active));
})();
