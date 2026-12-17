export function initAssociationEstablishment() {
    const form = document.querySelector('[data-establishment-form]');
    if (!form) return;

    const panels = [...form.querySelectorAll('[data-establishment-step]')];
    const progress = document.querySelector('[data-establishment-progress]');
    const steps = [...progress.querySelectorAll('[data-progress-step]')];
    let current = Math.max(0, panels.findIndex(panel => panel.dataset.establishmentStep === form.dataset.startStep));

    function showPanel(index, focus = true) {
        current = index;
        const step = Number(panels[current].dataset.establishmentStep);
        panels.forEach((panel, position) => { panel.hidden = position !== current; });
        for (const item of steps) {
            const position = Number(item.dataset.progressStep);
            item.classList.toggle('is-complete', position < step);
            if (position === step) item.setAttribute('aria-current', 'step');
            else item.removeAttribute('aria-current');
        }
        if (focus) panels[current].querySelector('[data-step-heading]')?.focus();
    }

    function validatePanel(index) {
        const invalid = panels[index].querySelector(':is(input, select, textarea):invalid:not([data-establishment-correction] *)');
        if (!invalid) return true;
        showPanel(index, false);
        invalid.reportValidity();
        return false;
    }

    form.addEventListener('click', (event) => {
        if (event.target.closest('[data-step-back]')) showPanel(current - 1);
        if (event.target.closest('[data-step-next]') && validatePanel(current)) showPanel(current + 1);
    });

    form.addEventListener('submit', (event) => {
        if (event.submitter?.formNoValidate) return;

        if (current < panels.length - 1) {
            event.preventDefault();
            if (validatePanel(current)) showPanel(current + 1);
        } else if (!panels.every((_, index) => validatePanel(index))) {
            event.preventDefault();
        }
    });

    // Validate one panel at a time so the browser can focus fields that need attention.
    form.noValidate = true;
    form.querySelectorAll('[data-step-next], [data-step-back]').forEach(button => { button.hidden = false; });
    progress.hidden = false;
    showPanel(current, false);
}
