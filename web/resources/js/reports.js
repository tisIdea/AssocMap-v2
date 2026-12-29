const tones = {
    actual: '#145a7d', target: '#48837c', forecast: '#7562ad', dry: '#428267', expense: '#ab621a',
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
    const intervals = series.length === 1 ? Math.min(4, maximum) : 4;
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
        const dashed = tone === 'target' || tone === 'forecast';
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
                if (series.length === 1 && step >= 42) {
                    ctx.fillText(String(value), x(index), y(value) - 6);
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
        observer.observe(chart);
    });
}
window.addEventListener('pageshow', () => {
    const form = document.querySelector('[data-report-filters]');
    if (form) {
        form.removeAttribute('aria-busy');
        form.querySelector('button').textContent = 'Apply filters';
    }
});
document.querySelector('[data-report-filters]')?.addEventListener('submit', event => {
    event.currentTarget.setAttribute('aria-busy', 'true');
    event.currentTarget.querySelector('button').textContent = 'Loading...';
});
