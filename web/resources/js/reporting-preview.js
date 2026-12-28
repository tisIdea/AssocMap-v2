const tones = {
    actual: '#416c90', target: '#48837c', forecast: '#7562ad', dry: '#428267', expense: '#a66d24',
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
    ctx.font = '11px Segoe UI, Arial, sans-serif';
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
    const left = 38;
    const right = 12;
    const top = 12;
    const bottom = height - 25;
    const usableWidth = width - left - right;
    const usableHeight = bottom - top;
    const maximum = Math.max(1, ...rows.flatMap(row => row.values.filter(value => value !== null)));
    const maximumRounded = Math.ceil(maximum / Math.pow(10, Math.floor(Math.log10(maximum)))) * Math.pow(10, Math.floor(Math.log10(maximum)));
    const step = usableWidth / Math.max(rows.length, 1);
    const x = index => left + step * (index + 0.5);
    const y = number => bottom - number / maximumRounded * usableHeight;
    ctx.fillStyle = '#53677a';
    ctx.textAlign = 'right';
    for (let index = 0; index <= 4; index++) {
        const value = maximumRounded * index / 4;
        const position = y(value);
        ctx.beginPath(); ctx.moveTo(left, position); ctx.lineTo(width - right, position);
        ctx.strokeStyle = '#dce5ec'; ctx.lineWidth = 1; ctx.stroke();
        ctx.fillText(shortNumber(value), left - 5, position + 3);
    }
    ctx.textAlign = 'center';
    const labelInterval = Math.max(1, Math.ceil(54 / step));
    rows.forEach((row, index) => {
        if (index % labelInterval === 0) ctx.fillText(row.label, x(index), bottom + 15, Math.max(step * labelInterval - 4, 18));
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
            const barWidth = Math.max(1, Math.min(22, step * 0.7 / series.length));
            rows.forEach((row, index) => {
                const value = row.values[seriesIndex];
                if (value === null || !Number.isFinite(value)) return;
                const start = x(index) + (seriesIndex - series.length / 2) * barWidth;
                const barHeight = Math.max(value === 0 ? 1 : 0, bottom - y(value));
                if (dashed) {
                    ctx.strokeStyle = color; ctx.lineWidth = 1.5; ctx.setLineDash([4, 2]);
                    ctx.strokeRect(start + 1, bottom - barHeight, Math.max(1, barWidth - 2), barHeight); ctx.setLineDash([]);
                } else { ctx.fillStyle = color; ctx.fillRect(start + 1, bottom - barHeight, Math.max(1, barWidth - 2), barHeight); }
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

function renderMap(map) {
    const size = sizeCanvas(map.querySelector('canvas'));
    if (!size) return;
    const { ctx, width, height } = size;
    const sites = Array.from(map.querySelectorAll('[data-longitude]'), (item, index) => ({ longitude: Number(item.dataset.longitude), latitude: Number(item.dataset.latitude), index: index + 1 }));
    const longitudes = sites.map(site => site.longitude);
    const latitudes = sites.map(site => site.latitude);
    const minX = Math.min(...longitudes) - 0.03, maxX = Math.max(...longitudes) + 0.03;
    const minY = Math.min(...latitudes) - 0.03, maxY = Math.max(...latitudes) + 0.03;
    ctx.strokeStyle = '#e0e7ed';
    for (let index = 1; index < 5; index++) {
        ctx.beginPath(); ctx.moveTo(width * index / 5, 0); ctx.lineTo(width * index / 5, height); ctx.stroke();
        ctx.beginPath(); ctx.moveTo(0, height * index / 5); ctx.lineTo(width, height * index / 5); ctx.stroke();
    }
    sites.forEach(site => {
        const x = 14 + (site.longitude - minX) / (maxX - minX) * (width - 28);
        const y = height - 14 - (site.latitude - minY) / (maxY - minY) * (height - 28);
        ctx.fillStyle = '#2878b5'; ctx.beginPath(); ctx.arc(x, y, 9, 0, Math.PI * 2); ctx.fill();
        ctx.fillStyle = '#fff'; ctx.textAlign = 'center'; ctx.fillText(String(site.index), x, y + 4);
    });
    ctx.fillStyle = '#526071'; ctx.textAlign = 'right'; ctx.fillText('N ↑', width - 10, 14);
}

function setupCalendar(calendar) {
    const from = document.getElementById('from');
    const to = document.getElementById('to');
    const initial = calendar.dataset.initialDate || '2026-12-27';
    const [year, month] = initial.split('-').map(Number);
    let current = new Date(year, month - 1, 1);
    const dayGrid = calendar.querySelector('[data-calendar-days]');
    const title = calendar.querySelector('[data-calendar-title]');
    const toDateString = date => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
    function draw() {
        title.textContent = current.toLocaleDateString('en', { month: 'long', year: 'numeric' });
        dayGrid.replaceChildren();
        for (let index = 0; index < current.getDay(); index++) dayGrid.append(document.createElement('span'));
        const count = new Date(current.getFullYear(), current.getMonth() + 1, 0).getDate();
        for (let day = 1; day <= count; day++) {
            const date = new Date(current.getFullYear(), current.getMonth(), day);
            const value = toDateString(date);
            const button = document.createElement('button');
            button.type = 'button'; button.textContent = String(day);
            button.setAttribute('aria-label', date.toLocaleDateString('en', { dateStyle: 'long' }));
            button.setAttribute('aria-pressed', String(value === from.value || value === to.value));
            button.classList.toggle('rp-in-range', value >= from.value && value <= to.value);
            button.addEventListener('click', () => {
                const event = document.querySelector(`[data-event-date="${value}"]`);
                if (event) { event.scrollIntoView({ block: 'start', behavior: 'auto' }); event.setAttribute('tabindex', '-1'); event.focus({ preventScroll: true }); return; }
                from.value = value; to.value = value;
                document.getElementById('period').value = 'custom';
                draw();
            });
            dayGrid.append(button);
        }
    }
    calendar.querySelector('[data-calendar-prev]').addEventListener('click', () => { current = new Date(current.getFullYear(), current.getMonth() - 1, 1); draw(); });
    calendar.querySelector('[data-calendar-next]').addEventListener('click', () => { current = new Date(current.getFullYear(), current.getMonth() + 1, 1); draw(); });
    from.addEventListener('change', draw); to.addEventListener('change', draw);
    draw();
}

function setupTimeline() {
    const dialog = document.querySelector('[data-event-dialog]');
    if (dialog) {
        let trigger = null;
        document.querySelectorAll('[data-event-open]').forEach(button => button.addEventListener('click', () => {
            trigger = button;
            for (const field of ['title', 'date', 'project', 'association', 'detail']) dialog.querySelector(`[data-dialog-${field}]`).textContent = button.dataset[field];
            dialog.showModal();
        }));
        dialog.querySelector('[data-dialog-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => trigger?.focus({ preventScroll: true }));
    }
}

function setupReportPagination(section) {
    const controls = section.querySelector('[data-pagination]');
    if (!controls) return;
    const rows = Array.from(section.querySelector('[data-paginated-table]').tBodies[0].rows);
    const size = 15;
    const count = Math.ceil(rows.length / size);
    let current = 0;
    function draw() {
        rows.forEach((row, index) => { row.hidden = index < current * size || index >= (current + 1) * size; });
        controls.querySelector('[data-page-status]').textContent = `Page ${current + 1} of ${count}`;
        controls.querySelector('[data-page-prev]').disabled = current === 0;
        controls.querySelector('[data-page-next]').disabled = current === count - 1;
    }
    controls.querySelector('[data-page-prev]').addEventListener('click', () => { current--; draw(); });
    controls.querySelector('[data-page-next]').addEventListener('click', () => { current++; draw(); });
    draw();
}

const observer = new ResizeObserver(entries => entries.forEach(entry => {
    const element = entry.target;
    if (element.matches('[data-chart]')) renderChart(element);
    else renderMap(element);
}));
document.querySelectorAll('[data-chart], [data-site-map]').forEach(element => observer.observe(element));
document.querySelectorAll('[data-calendar]').forEach(setupCalendar);
setupTimeline();
document.querySelectorAll('[data-report-section]').forEach(setupReportPagination);
const offline = document.querySelector('[data-offline]');
function setOffline() { offline.hidden = navigator.onLine; }
window.addEventListener('online', setOffline);
window.addEventListener('offline', setOffline);
setOffline();
