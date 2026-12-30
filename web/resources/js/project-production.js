import '../css/projects/inventory.css';
import '../css/projects/production.css';
import { setupDimensions } from './unit-dimensions';
import { harvestEditor, initializeHarvest } from './project-harvest';

const successMessages = {
    dimensions: 'Historical dimensions verified for this cycle.',
    stock: 'Stocking recorded. The cycle and available inventory have been updated.',
    register: 'Existing cycle registered. Its linked inventory, if applicable, has been updated.',
    defaults: 'Production defaults saved for new cycles.',
    adjust: 'Forecast updated. The original forecast remains in the cycle history.',
    correct: 'Stocking corrected. The original stocking date and audit history were preserved.',
    void: 'Stocking voided. Project status, unit availability and eligible inventory were updated.',
    harvest: 'Harvest recorded. The cycle status and harvested quantity have been updated.',
    'loss-direct': 'On-site loss confirmed. The cycle has closed.',
    'loss-confirm': 'Remaining loss confirmed. The cycle has closed.',
    'loss-return': 'Report returned for correction.',
    'loss-resubmit': 'Report resubmitted for verification.',
    'loss-dismiss': 'Report dismissed. The cycle remains Growing.',
    'loss-withdraw': 'Report withdrawn. The cycle remains Growing.',
    loss: 'Production loss reported. The cycle remains Growing.',
    'harvest-correct': 'Harvest corrected. The original recorder and audit history were preserved.',
};

function errorMessage(status) {
    return {
        401: 'Sign in again to continue.',
        403: 'You do not have permission to complete this action.',
        404: 'This record is no longer available. Return to Production to check its current state.',
        419: 'Your session expired. Sign in again to continue.',
        422: 'Check the values below.',
        429: 'Too many requests. Wait a moment before retrying.',
    }[status] ?? 'Production information is temporarily unavailable.';
}

async function get(path) {
    const response = await fetch(path, {
        headers: { Accept: 'application/json' },
        cache: 'no-store',
        signal: AbortSignal.timeout(15000),
    });
    if (response.redirected) throw new Error(errorMessage(401));
    if (response.status === 422) {
        const { errors } = await response.json();
        throw new Error(Object.values(errors ?? {}).flat()[0] ?? errorMessage(422));
    }
    if (!response.ok) throw new Error(errorMessage(response.status));
    if (!response.headers.get('content-type')?.includes('application/json')) throw new Error(errorMessage(500));
    return response.json();
}

async function getChoices(path) {
    const url = new URL(path, location.origin);
    const items = [];
    for (let page = 1; ; page++) {
        url.searchParams.set('page', page);
        const result = await get(url);
        items.push(...result.data);
        if (!result.next_page_url) return items;
    }
}

function replaceChoices(select, placeholder, choices) {
    const selected = select.value;
    select.replaceChildren(new Option(placeholder, ''), ...choices.map(([id, label]) => new Option(label, id)));
    if (choices.some(([id]) => id === selected)) select.value = selected;
}

function setupStart(editor, config, mode) {
    const form = editor.querySelector('form');
    const site = editor.querySelector('[data-site]');
    const unit = editor.querySelector('[data-unit]');
    const funding = form.elements.funding_source;
    const input = form.elements.input_id;
    const kg = form.elements.kg;
    const investment = form.elements.investment_id;
    const date = form.elements.stocked_on;
    const register = mode === 'register';
    let units = [];
    let inputs = [];

    function currentUnit() {
        return units.find(item => item.id === unit.value);
    }

    function updateUnit() {
        const condition = site.selectedOptions[0]?.dataset.condition;
        const choices = units.filter(item => item.site_id === site.value);
        replaceChoices(unit, 'Select a Ready unit', choices.map(item => [item.id, item.label]));
        const selected = currentUnit();
        date.min = [selected?.closed_on, !register && selected?.inspected_on, '0001-01-01'].filter(Boolean).sort().at(-1);
        editor.querySelector('[data-unit-measurements]').textContent = selected
            ? [selected.dimensions, 'Latest Ready inspection ' + selected.inspected_on,
                selected.closed_on && 'Previous closure ' + selected.closed_on,
                register && 'Current measurements are not copied to historical cycles.'].filter(Boolean).join(' · ')
            : 'Choose a Ready unit.';
        editor.querySelector('[data-unit-state]').textContent = condition === 'damaged' ? 'This site is damaged. Select a Ready site.'
            : condition === 'not_ready' ? 'Ask the assigned Field Officer to mark this site Ready in Sites & Units.'
            : site.value && !choices.length ? 'No available Ready units at this site. Check Sites & Units for inspection or occupancy.'
                : selected ? `${selected.label} · ${selected.unit_type.replaceAll('_', ' ')} · Ready site · Available unit` : '';
    }

    function updateMaterial() {
        const choices = register ? inputs.filter(item => item.funding_source === funding.value) : inputs;
        replaceChoices(input, register ? 'None — keep inventory unchanged' : 'Select received material',
            choices.map(item => [item.id, `${item.item} · ${config.funding[item.funding_source]} · ${item.available} ${item.unit} available`]));
        const selected = choices.find(item => item.id === input.value);
        const weight = selected?.unit.toLowerCase() === 'kg';
        kg.closest('[data-kg]').hidden = !weight;
        kg.disabled = !weight;
        kg.required = weight;
        form.elements.stocked_count.setCustomValidity('');
        kg.setCustomValidity('');
        editor.querySelector('[data-input-state]').textContent = selected
            ? `${config.funding[selected.funding_source]} · Available balance: ${selected.available} ${selected.unit}`
            : !choices.length && (!register || funding.value) ? 'No compatible received material is available for this selection.' : '';
        return selected;
    }

    function updateInvestment(material) {
        const association = (register ? funding.value : material?.funding_source) === 'association';
        const required = association && (!register || config.restockedUnits.includes(unit.value));
        investment.closest('[data-investment]').hidden = !association;
        investment.disabled = !association;
        investment.required = required;
        if (!association) return;

        const plans = config.investments.filter(plan => (!date.value || plan.date <= date.value)
            && (!plan.linked || plan.input === (input.value || null)));
        replaceChoices(investment, required ? 'Select an eligible investment' : 'None',
            plans.map(plan => [plan.id, `Investment · ${plan.date} · ${plan.id.slice(0, 8)}`]));
        editor.querySelector('[data-investment-state]').textContent = required && !plans.length
            ? 'No eligible restocking investment is available. Ask the Treasurer to check the investment record and its date before stocking.' : '';
    }

    const preview = editor.querySelector('[data-preview-state]');
    const density = editor.querySelector('[data-density]');
    const retry = editor.querySelector('[data-preview-retry]');
    let revision = 0;
    let timer;
    function refreshPreview() {
        const version = ++revision;
        clearTimeout(timer);
        density.textContent = 'Unavailable';
        retry.hidden = true;
        preview.replaceChildren();
        const count = form.elements.stocked_count;
        count.setCustomValidity('');
        kg.setCustomValidity('');
        if (!unit.value || !date.value || (!register && !input.value)) return;
        if (!date.validity.valid) {
            preview.textContent = 'Choose a date from ' + date.min + ' through ' + date.max + '.';
            return;
        }
        const url = new URL(config.preview, location.origin);
        for (const [name, value] of Object.entries({ mode, unit_id: unit.value, input_id: input.value,
            stocked_on: date.value, stocked_count: count.value, kg: kg.disabled ? '' : kg.value })) {
            if (value) url.searchParams.set(name, value);
        }
        preview.textContent = 'Checking dated inventory…';
        count.setCustomValidity('Wait for the inventory check.');
        timer = setTimeout(async () => {
            try {
                const result = await get(url);
                if (revision !== version) return;
                const inventory = result.inventory;
                density.textContent = result.density;
                preview.replaceChildren();
                if (inventory) {
                    const rows = [
                        ['Total effective receipts', inventory.received],
                        ['Current remaining inventory', inventory.remaining],
                        ['Available on ' + date.value, inventory.on_date],
                        ['Maximum allocation on ' + date.value, inventory.maximum],
                    ];
                    for (const [label, value] of rows) {
                        const row = document.createElement('p');
                        row.textContent = label + ' · ' + value + ' ' + inventory.unit;
                        preview.append(row);
                    }
                    if (inventory.first_receipt && date.value < inventory.first_receipt) {
                        preview.append('First receipt on ' + inventory.first_receipt + '.');
                    } else if (inventory.limiting_date !== date.value) {
                        preview.append('Reserves inventory for allocations on ' + inventory.limiting_date + '.');
                    }
                } else preview.textContent = 'Inventory unchanged.';
                count.setCustomValidity('');
                if (result.exceeds) {
                    (kg.disabled ? count : kg).setCustomValidity('Maximum allocation is ' + inventory.maximum + ' ' + inventory.unit + '.');
                }
            } catch (error) {
                if (revision !== version) return;
                preview.textContent = error instanceof TypeError ? 'Unable to check inventory. Check your connection.' : error.message;
                count.setCustomValidity('Review the date and retry the inventory check.');
                retry.hidden = false;
            }
        }, 250);
    }
    retry.addEventListener('click', refreshPreview);
    function update() {
        updateUnit();
        const material = updateMaterial();
        updateInvestment(material);
        refreshPreview();
        const quantity = form.elements.stocked_count.value;
        editor.querySelector('[data-production-review]').textContent = [
            currentUnit()?.label, date.value, quantity ? `${quantity} stocked` : '',
            kg.required && kg.value ? `${kg.value} kg allocated` : '', config.funding[funding?.value ?? material?.funding_source],
        ].filter(Boolean).join(' · ');
    }

    form.addEventListener('input', event => {
        if (event.target.matches('select, input[type="date"], [name="kg"], [name="stocked_count"]')) update();
    });
    editor.addEventListener('refresh-preview', update);
    return choices => {
        [units, inputs] = choices;
        update();
    };
}

function displayErrors(form, message, errors = {}) {
    const panel = form.querySelector('[data-production-errors]');
    form.querySelectorAll('[aria-invalid]').forEach(field => {
        field.removeAttribute('aria-invalid');
        field.removeAttribute('aria-describedby');
    });
    panel.replaceChildren();
    panel.hidden = !message;
    if (!message) return;
    const description = document.createElement('p');
    description.textContent = message;
    panel.append(description);
    if (Object.keys(errors).length > 0) {
        const list = document.createElement('ul');
        panel.append(list);
        for (const [field, messages] of Object.entries(errors)) {
            for (const detail of messages) {
                const entry = document.createElement('li');
                entry.textContent = detail;
                entry.id = `production-error-${form.closest('dialog').dataset.productionEditor}-${list.children.length}`;
                list.append(entry);
                form.elements.namedItem(field)?.setAttribute('aria-invalid', 'true');
                form.elements.namedItem(field)?.setAttribute('aria-describedby', entry.id);
            }
        }
    }
    panel.focus();
}

function requestBody(form, mode) {
    const data = Object.fromEntries(new FormData(form));
    delete data._token;
    if (mode === 'defaults' || mode === 'adjust') {
        const survival = data.survival_fraction;
        data.survival_fraction = survival ? (Number(survival) / 100).toFixed(6) : '';
    }
    for (const [name, value] of Object.entries(data)) {
        if (value !== '') continue;
        if (mode === 'defaults') data[name] = null;
        else delete data[name];
    }
    return JSON.stringify({ ...data, operation_key: crypto.randomUUID() });
}

function setupMonitoring(root, config) {
    const monitoring = root.querySelector('[data-monitoring]');
    if (!monitoring) return;
    const state = monitoring.querySelector('[data-monitor-status]');
    const retry = monitoring.querySelector('[data-monitor-retry]');
    const progress = monitoring.querySelector('[data-monitor-progress]');

    async function load() {
        retry.hidden = true;
        state.textContent = 'Loading schedule…';
        try {
            const forecast = await get(config.monitor);
            const growing = monitoring.dataset.growing === 'yes';
            const days = Number(monitoring.dataset.duration);
            const daysBetween = (start, end) => Math.round((Date.parse(end) - Date.parse(start)) / 86400000);
            const remaining = forecast.expected_harvest_on && growing
                ? daysBetween(config.today, forecast.expected_harvest_on) : null;
            state.textContent = [
                forecast.schedule, forecast.estimate_flag, remaining > 0 ? `${remaining} days remaining` : '',
            ].filter(Boolean).join(' · ') || (growing ? 'Schedule available.' : 'This cycle has ended.');
            if (days > 0 && growing) {
                const elapsed = Math.max(0, daysBetween(monitoring.dataset.started, config.today));
                const bar = progress.querySelector('progress');
                bar.max = days;
                bar.value = Math.min(days, elapsed);
                progress.querySelector('[data-monitor-caption]').textContent = `${elapsed} of ${days} estimated days elapsed`;
                progress.hidden = false;
            }
        } catch (error) {
            state.textContent = error instanceof TypeError || error.name === 'TimeoutError' ? 'Unable to load the schedule. Check your connection.' : error.message;
            retry.hidden = false;
        }
    }

    retry.addEventListener('click', load);
    load();
}

function initialize(root) {
    const config = JSON.parse(root.dataset.production);
    const pendingNotice = root.querySelector('[data-production-pending]');
    const success = root.querySelector('[data-production-success]');
    let pending;
    let busy = false;
    const detailUrl = id => {
        const url = new URL(config.overview);
        url.searchParams.set('cycle', id);
        return url;
    };
    setupMonitoring(root, config);
    initializeHarvest(root, config.harvest, get);

    function openPending() {
        if (!pending.editor.open) pending.editor.showModal();
        pending.editor.querySelector('[data-production-submit]').focus();
    }

    function confirmed(mode, id, harvestWrite) {
        const link = success.querySelector('[data-success-detail]');
        const back = success.querySelector('[data-success-return]');
        const refreshed = !harvestWrite && id ? detailUrl(id) : mode === 'defaults' ? config.overview : location.href;
        success.querySelector('[data-success-message]').textContent = successMessages[mode];
        link.href = refreshed;
        link.hidden = harvestWrite || mode === 'defaults' || mode === 'void';
        back.href = harvestWrite ? refreshed : config.overview;
        if (harvestWrite) back.textContent = 'Return to Harvests';
        const reload = () => location.reload();
        const keepsCurrentView = harvestWrite || (!id && mode !== 'defaults' && mode !== 'void');
        if (keepsCurrentView) {
            (harvestWrite ? back : link).addEventListener('click', event => {
                event.preventDefault();
                reload();
            }, { once: true });
        }
        success.addEventListener('close', () => {
            if (keepsCurrentView) reload();
            else location.assign(mode === 'void' ? config.overview : refreshed);
        }, { once: true });
        success.showModal();
    }

    root.querySelector('[data-production-resume]')?.addEventListener('click', openPending);
    window.addEventListener('beforeunload', event => {
        if (!pending) return;
        event.preventDefault();
        event.returnValue = '';
    });
    root.querySelectorAll('[data-production-editor]').forEach(editor => {
        const mode = editor.dataset.productionEditor;
        const trigger = root.querySelector(`[data-production-open="${mode}"]`);
        const form = editor.querySelector('form');
        const submit = editor.querySelector('[data-production-submit]');
        const close = editor.querySelector('[data-production-close]');
        const fields = editor.querySelector('[data-production-fields]');
        const state = editor.querySelector('[data-options-state]');
        const retry = editor.querySelector('[data-options-retry]');
        const saveLabel = submit.textContent;
        const start = ['stock', 'register'].includes(mode);
        const harvest = editor.hasAttribute('data-harvest-editor') ? harvestEditor(editor, config.harvest, get) : null;
        const created = start || ['harvest', 'loss'].includes(mode);
        const back = editor.querySelector('[data-review-back]');
        if (mode === 'dimensions') setupDimensions(editor.querySelector('[data-dimensions]'));
        const setChoices = start ? setupStart(editor, config, mode) : null;
        let optionsReady = !state;
        let optionsVersion = 0;

        function controls() {
            fields.disabled = !optionsReady || Boolean(pending);
            submit.disabled = !optionsReady || busy;
            close.disabled = busy;
            close.textContent = pending ? 'Close' : 'Cancel';
            submit.textContent = busy ? 'Saving…' : pending ? 'Retry Same Submission' : submit.dataset.readyLabel ?? saveLabel;
            if (back) back.disabled = Boolean(pending);
            pendingNotice.hidden = !pending || busy;
        }

        async function loadOptions() {
            const version = ++optionsVersion;
            optionsReady = false;
            controls();
            state.hidden = false;
            state.textContent = 'Loading options…';
            retry.hidden = true;
            try {
                if (start) {
                    const choices = await Promise.all([getChoices(config.ready), getChoices(config.stockable)]);
                    if (version !== optionsVersion) return;
                    setChoices(choices);
                } else if (harvest) {
                    await harvest.load();
                } else {
                    const { data } = await get(config.defaults);
                    form.elements.survival_fraction.value = data?.survival_fraction == null ? '' : Number((Number(data.survival_fraction) * 100).toFixed(4));
                    form.elements.expected_kg_each.value = data?.expected_kg_each ?? '';
                    form.elements.culture_duration_days.value = data?.culture_duration_days ?? '';
                }
                optionsReady = true;
                state.hidden = true;
            } catch (error) {
                if (version !== optionsVersion) return;
                state.textContent = error instanceof TypeError || error.name === 'TimeoutError' ? 'Unable to load options. Check your connection.' : error.message;
                retry.hidden = false;
            } finally {
                controls();
            }
        }

        trigger.disabled = false;
        trigger.addEventListener('click', () => {
            if (pending) return openPending();
            harvest?.edit();
            editor.showModal();
            editor.querySelector('h2').focus();
            displayErrors(form, '');
            if (start || (state && !optionsReady && state.hidden)) loadOptions();
        });
        retry?.addEventListener('click', loadOptions);
        close.addEventListener('click', () => editor.close());
        editor.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
        editor.addEventListener('close', () => { if (!success.open) trigger.focus(); });

        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (busy || !optionsReady || (pending && pending.editor !== editor)) return;
            if (!pending) {
                if (harvest?.review()) return;
                const unit = editor.querySelector('[data-unit]')?.value;
                pending = { editor, path: form.dataset.path.replace('UNIT_ID', unit), body: requestBody(form, mode), uncertain: false };
            }
            busy = true;
            controls();
            displayErrors(form, '');
            try {
                const response = await fetch(pending.path, {
                    method: form.dataset.method,
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value },
                    body: pending.body,
                    cache: 'no-store',
                    signal: AbortSignal.timeout(15000),
                });
                if (response.status === (created ? 201 : 204)) {
                    const id = created ? (await response.json()).id : null;
                    if (created && !id) throw new Error('Missing confirmation');
                    pending = null;
                    editor.close();
                    confirmed(mode, id, Boolean(harvest));
                    return;
                }
                if (response.ok || response.status >= 500) throw new Error('Confirmation unavailable');
                const validation = response.status === 422 ? (await response.json()).errors : {};
                if (!pending.uncertain) {
                    pending = null;
                    harvest?.edit();
                    if (start) editor.dispatchEvent(new Event('refresh-preview'));
                }
                displayErrors(form, (pending ? 'Save still unconfirmed. ' : '') + errorMessage(response.status), validation);
            } catch {
                pending.uncertain = true;
                displayErrors(form, 'Save unconfirmed. Check your connection, then retry the original submission.');
            } finally {
                busy = false;
                controls();
            }
        });
    });
    if (config.harvest?.openRecord) {
        const address = new URL(location.href);
        address.searchParams.delete('record_harvest');
        history.replaceState(history.state, '', address);
        root.querySelector('[data-production-open="harvest"]')?.click();
    }
}

document.querySelectorAll('[data-production]').forEach(initialize);
