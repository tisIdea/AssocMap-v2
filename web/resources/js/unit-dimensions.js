export function setupDimensions(panel) {
    const method = panel.querySelector('select');
    const choices = Array.from(method.options);
    function update() {
        const kind = method.value;
        panel.querySelectorAll('[data-methods], [data-verification]').forEach(label => {
            const field = label.querySelector('input, textarea');
            const show = Boolean(kind) && (!label.dataset.methods || label.dataset.methods.split(' ').includes(kind));
            const optional = field.name === 'depth_m' && kind.endsWith('pond');
            label.hidden = field.disabled = !show;
            field.required = show && !optional;
            if (field.name === 'depth_m') label.querySelector('[data-optional]').hidden = !optional;
        });
    }
    method.addEventListener('change', update);
    update();
    return (methods, unit) => {
        panel.querySelector('[data-current-dimensions]').textContent = methods.length
            ? 'Current measurements · ' + (unit?.dimension_summary ?? 'Unavailable')
            : 'No measurement method is configured for this commodity and production system.';
        method.replaceChildren(...choices.filter(option => !option.value || methods.includes(option.value)));
        method.value = '';
        method.disabled = !methods.length;
        update();
    };
}
