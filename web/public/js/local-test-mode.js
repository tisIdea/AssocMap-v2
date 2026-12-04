// This control is rendered only in the local environment. It does not submit data.
(() => {
    const key = 'assocmap-local-test-mode';
    let active = false;
    try { active = sessionStorage.getItem(key) === 'on'; } catch (_) { /* Storage may be unavailable. */ }
    const button = document.querySelector('[data-test-mode]');
    const label = button?.querySelector('[data-test-mode-label]');
    const render = () => {
        if (!button || !label) return;
        button.setAttribute('aria-pressed', String(active));
        label.textContent = `Test mode: ${active ? 'On' : 'Off'}`;
    };
    const panel = document.querySelector('.local-test-panel');
    const move = document.querySelector('[data-test-move]');
    const positionKey = 'assocmap-local-test-position';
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
    try {
        const saved = JSON.parse(sessionStorage.getItem(positionKey));
        if (saved && Number.isFinite(saved.left) && Number.isFinite(saved.top)) position(saved.left, saved.top);
    } catch (_) { /* Use the default position. */ }
    let drag = null;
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
    window.AssocMapTestMode = { enabled: () => active };
    render();
    button?.addEventListener('click', () => {
        active = !active;
        try { sessionStorage.setItem(key, active ? 'on' : 'off'); } catch (_) { /* Keep it active for this page. */ }
        render();
        window.dispatchEvent(new CustomEvent('assocmap-test-mode-change', { detail: { enabled: active } }));
    });
})();
