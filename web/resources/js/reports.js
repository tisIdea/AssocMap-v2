const tones = {
    actual: '#145a7d', target: '#48837c', fresh: '#327954', dry: '#ab621a', expense: '#ab621a',
};

function sizeCanvas(canvas) {
    const width = canvas.clientWidth;
    const height = canvas.clientHeight;
    if (!width || !height) return null;
    const ratio = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = Math.round(width * ratio);
    canvas.height = Math.round(height * ratio);
    const ctx = canvas.getContext('2d');
    if (!ctx) return null;
    ctx.scale(ratio, ratio);
    ctx.font = '12px Segoe UI, Arial, sans-serif';
    return { ctx, width, height };
}

function shortNumber(number) {
    return new Intl.NumberFormat('en', { notation: 'compact', maximumFractionDigits: 1 }).format(number);
}

function chartModel(chart) {
    const table = chart.querySelector('[data-chart-table]');
    const series = Array.from(table.querySelectorAll('[data-series]'), cell => cell.dataset.series);
    const rows = Array.from(table.tBodies[0].rows, row => ({
        label: row.cells[0].textContent.trim(),
        values: Array.from(row.cells).slice(1).map(cell => cell.dataset.value === '' ? null : Number(cell.dataset.value)),
    }));
    return { series, rows };
}

function plotVertical(ctx, width, height, rows, series, line) {
    const left = 44;
    const right = 12;
    const top = 18;
    const bottom = height - 25;
    const usableWidth = width - left - right;
    const usableHeight = bottom - top;
    const maximum = Math.max(1, ...rows.flatMap(row => row.values.filter(value => value !== null)));
    const intervals = !line && series.length === 1 ? Math.min(4, maximum) : 4;
    const maximumRounded = Math.ceil(maximum / intervals) * intervals;
    const step = usableWidth / Math.max(rows.length, 1);
    const x = index => left + step * (index + 0.5);
    const y = number => bottom - number / maximumRounded * usableHeight;
    ctx.fillStyle = '#53677a';
    ctx.textAlign = 'right';
    for (let index = 0; index <= intervals; index++) {
        const value = maximumRounded * index / intervals;
        const position = y(value);
        ctx.beginPath(); ctx.moveTo(left, position); ctx.lineTo(width - right, position);
        ctx.strokeStyle = '#dce5ec'; ctx.lineWidth = 1; ctx.stroke();
        ctx.fillText(shortNumber(value), left - 5, position + 3);
    }
    ctx.textAlign = 'center';
    const labelInterval = Math.max(1, Math.ceil(64 / step));
    rows.forEach((row, index) => {
        if (index % labelInterval === 0) ctx.fillText(row.label, Math.min(x(index), width - 32), bottom + 18, 60);
    });
    series.forEach((tone, seriesIndex) => {
        const color = tones[tone] || tones.actual;
        const dashed = tone === 'target';
        if (line) {
            ctx.strokeStyle = color; ctx.lineWidth = 2;
            ctx.setLineDash(dashed ? [5, 4] : []);
            let previous = null;
            rows.forEach((row, index) => {
                const value = row.values[seriesIndex];
                if (value === null || !Number.isFinite(value)) { previous = null; return; }
                if (previous !== null) {
                    ctx.beginPath(); ctx.moveTo(previous.x, previous.y); ctx.lineTo(x(index), y(value)); ctx.stroke();
                }
                ctx.fillStyle = color; ctx.beginPath(); ctx.arc(x(index), y(value), 2.8, 0, Math.PI * 2); ctx.fill();
                previous = { x: x(index), y: y(value) };
            });
            ctx.setLineDash([]);
        } else {
            const barWidth = Math.max(1, Math.min(36, step * 0.7 / series.length));
            rows.forEach((row, index) => {
                const value = row.values[seriesIndex];
                if (value === null || !Number.isFinite(value)) return;
                const start = x(index) + (seriesIndex - series.length / 2) * barWidth;
                const barHeight = Math.max(0, bottom - y(value));
                if (dashed) {
                    ctx.strokeStyle = color; ctx.lineWidth = 1.5; ctx.setLineDash([4, 2]);
                    ctx.strokeRect(start + 1, bottom - barHeight, Math.max(1, barWidth - 2), barHeight); ctx.setLineDash([]);
                } else { ctx.fillStyle = color; ctx.fillRect(start + 1, bottom - barHeight, Math.max(1, barWidth - 2), barHeight); }
                if (series.length === 1 && step >= 54) {
                    ctx.fillText(shortNumber(value), x(index), y(value) - 6, step - 4);
                }
            });
        }
    });
}

function plotHorizontal(ctx, width, height, rows, series) {
    const left = Math.min(114, width * 0.42);
    const rangeWidth = width - left - 24;
    const step = (height - 12) / rows.length;
    const maximum = Math.max(1, ...rows.flatMap(row => row.values.filter(value => value !== null)));
    rows.forEach((row, index) => {
        const center = 6 + step * (index + 0.5);
        ctx.textAlign = 'right'; ctx.fillStyle = '#53677a';
        ctx.fillText(row.label, left - 6, center + 4, left - 12);
        const barHeight = Math.min(12, step * 0.76 / series.length);
        series.forEach((tone, seriesIndex) => {
            const value = row.values[seriesIndex];
            if (value === null || !Number.isFinite(value)) return;
            const color = tones[tone] || tones.actual;
            const y = center + (seriesIndex - series.length / 2) * barHeight;
            const barWidth = rangeWidth * value / maximum;
            if (tone === 'target') {
                ctx.setLineDash([4, 2]); ctx.strokeStyle = color; ctx.strokeRect(left, y, barWidth, Math.max(1, barHeight - 1)); ctx.setLineDash([]);
            } else { ctx.fillStyle = color; ctx.fillRect(left, y, Math.max(1, barWidth), Math.max(1, barHeight - 1)); }
            ctx.textAlign = 'left'; ctx.fillStyle = '#40546a'; ctx.fillText(shortNumber(value), left + barWidth + 3, y + barHeight - 1, 26);
        });
    });
}

function renderChart(chart) {
    const canvas = chart.querySelector('canvas');
    const size = sizeCanvas(canvas);
    if (!size) return;
    const { ctx, width, height } = size;
    const { rows, series } = chartModel(chart);
    if (!rows.some(row => row.values.some(value => value !== null && Number.isFinite(value)))) {
        ctx.fillStyle = '#526071'; ctx.textAlign = 'center'; ctx.fillText('No observations in this period', width / 2, height / 2); return;
    }
    if (chart.dataset.chart === 'horizontal') plotHorizontal(ctx, width, height, rows, series);
    else plotVertical(ctx, width, height, rows, series, chart.dataset.chart === 'line');
}


if ('ResizeObserver' in window) {
    const observer = new ResizeObserver(entries => entries.forEach(({target}) => renderChart(target)));
    document.querySelectorAll('[data-chart]').forEach(chart => {
        const canvas = chart.querySelector('canvas');
        if (!canvas.getContext('2d')) return;
        canvas.hidden = false;
        chart.querySelector('details').open = false;
        inspectChart(chart, canvas);
        observer.observe(chart);
    });
}
function inspectChart(chart, canvas) {
    const table = chart.querySelector('[data-chart-table]');
    const tip = chart.querySelector('.rp-tip');
    const labels = Array.from(table.querySelectorAll('[data-series]'), cell => cell.textContent.trim());
    const rows = table.tBodies[0].rows;
    let current = -1;
    const hide = () => { tip.hidden = true; };
    function show(index) {
        const cells = Array.from(rows[index].cells, cell => cell.textContent.trim());
        current = index;
        tip.textContent = [cells[0], ...labels.map((label, i) => label + ' · ' + cells[i + 1])].join('\n');
        tip.hidden = false;
        const x = 44 + (index + .5) * (canvas.clientWidth - 56) / rows.length;
        tip.style.left = Math.max(0, Math.min(x - tip.offsetWidth / 2, canvas.clientWidth - tip.offsetWidth)) + 'px';
    }
    function point(event) {
        const bounds = canvas.getBoundingClientRect();
        const position = (event.clientX - bounds.left - 44) / (bounds.width - 56);
        const index = Math.max(0, Math.min(rows.length - 1, Math.floor(position * rows.length)));
        if (tip.hidden || current !== index) show(index);
    }
    canvas.addEventListener('pointermove', event => { if (event.pointerType === 'mouse') point(event); });
    canvas.addEventListener('pointerdown', point);
    canvas.addEventListener('pointerleave', event => { if (event.pointerType === 'mouse') hide(); });
    canvas.addEventListener('blur', hide);
    canvas.addEventListener('focus', () => { if (canvas.matches(':focus-visible')) show(Math.max(0, current)); });
    canvas.addEventListener('keydown', event => {
        if (event.key === 'Escape') return hide();
        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        const next = current + (event.key === 'ArrowLeft' ? -1 : 1);
        show(({ Home: 0, End: rows.length - 1 })[event.key] ?? Math.max(0, Math.min(rows.length - 1, next)));
    });
    document.addEventListener('pointerdown', event => { if (event.target !== canvas) hide(); });
}

function setupFilters(form) {
    const dialog = document.querySelector('.rp-dialog');
    if (!dialog?.showModal) return;
    const content = dialog.querySelector('[data-dialog-content]');
    const title = dialog.querySelector('h2');
    dialog.querySelector('[data-dismiss]').addEventListener('click', () => dialog.close());
    const secondary = form.querySelector('.rp-filters');
    const fields = secondary.querySelector('.rp-secondary');
    secondary.querySelector('summary').addEventListener('click', event => {
        if (!window.matchMedia('(max-width: 55rem)').matches || secondary.open) return;
        event.preventDefault();
        title.textContent = 'Filters';
        const inputs = Array.from(fields.querySelectorAll('select, input'));
        const before = inputs.map(input => input.value);
        const apply = document.createElement('button');
        apply.className = 'workspace-button';
        apply.textContent = 'Apply filters';
        apply.type = 'button';
        apply.addEventListener('click', () => {
            if (inputs.every(input => input.reportValidity())) dialog.close('apply');
        });
        content.replaceChildren(fields, apply);
        dialog.returnValue = '';
        dialog.addEventListener('close', () => {
            secondary.append(fields);
            if (dialog.returnValue === 'apply') form.requestSubmit();
            else inputs.forEach((input, index) => { input.value = before[index]; });
        }, { once: true });
        dialog.showModal();
        inputs[0].focus();
    });

    form.querySelectorAll('[data-find]').forEach(button => {
        button.hidden = false;
        const select = button.parentElement.querySelector('select');
        const choices = Array.from(select.options);
        button.addEventListener('click', () => {
            title.textContent = button.getAttribute('aria-label');
            const input = document.createElement('input');
            input.type = 'search';
            input.placeholder = title.textContent;
            input.setAttribute('aria-label', title.textContent);
            const list = document.createElement('div');
            list.className = 'rp-results';
            const status = document.createElement('p');
            status.className = 'rp-hint';
            status.setAttribute('role', 'status');
            function render() {
                const term = input.value.trim().toLowerCase();
                const matches = choices.filter(option => option.text.toLowerCase().includes(term));
                list.replaceChildren();
                status.textContent = !matches.length ? 'No matches. Try another name.'
                    : matches.length > 50 ? 'Showing the first 50 results. Type more to narrow the list.' : '';
                for (const option of matches.slice(0, 50)) {
                    const item = document.createElement('button');
                    item.type = 'button';
                    item.textContent = option.text;
                    if (option.selected) item.setAttribute('aria-current', 'true');
                    item.addEventListener('click', () => {
                        select.value = option.value;
                        dialog.close();
                    });
                    list.append(item);
                }
            }
            input.addEventListener('input', render);
            input.addEventListener('keydown', event => {
                if (event.key === 'ArrowDown') { event.preventDefault(); list.firstElementChild?.focus(); }
                if (event.key === 'Enter' && !event.isComposing) {
                    event.preventDefault();
                    list.firstElementChild?.click();
                }
            });
            content.replaceChildren(input, status, list);
            render();
            dialog.showModal();
            input.focus();
        });
    });
}

const filters = document.querySelector('[data-report-filters]');
if (filters) setupFilters(filters);
document.querySelectorAll('[data-rp-submit]').forEach(form => {
    const submit = form.querySelector('[type=submit]');
    const label = submit.textContent;
    form.addEventListener('submit', () => {
        form.setAttribute('aria-busy', 'true');
        submit.textContent = 'Loading…';
    });
    window.addEventListener('pageshow', () => {
        form.removeAttribute('aria-busy');
        submit.textContent = label;
    });
});
