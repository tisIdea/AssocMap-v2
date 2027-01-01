import '../css/projects/inventory.css';
import { setupDimensions } from './unit-dimensions';
import '../css/projects/sites-units.css';

const actions = {
    ready: { title: 'Mark Site Ready', save: 'Mark Ready', success: 'Site marked Ready.' },
    hold: { title: 'Mark Site Not Ready', save: 'Mark Not Ready', success: 'Site marked Not Ready. Existing cycles are unchanged.' },
    reportDamage: {
        title: 'Report Site Damage', save: 'Report Damage',
        success: 'Damage recorded. The site is Not Ready. Previously Ready units are now Planned.',
        notice: 'Reporting damage blocks new stocking and returns Ready units to Planned. Existing cycles continue.',
        fields: { findings: 'damage_findings' },
    },
    clearDamage: {
        title: 'Clear Site Damage', save: 'Clear Damage',
        success: 'Damage cleared. The Field Officer must verify the site and reinspect affected units before stocking.',
        notice: 'The site will remain Not Ready after clearance. Review the linked issue separately.',
        fields: { inspected_on: 'clearance_date', findings: 'clearance_findings' },
    },
    register: { title: 'Register Production Unit', save: 'Register Unit', success: 'Production unit registered as Planned.' },
    inspect: { title: 'Conduct Unit Inspection', save: 'Mark as Ready', success: 'Inspection recorded. The unit is Ready.', keyed: true },
    reactivate: { title: 'Reactivate Production Unit', save: 'Reactivate Unit', success: 'Production unit reactivated. The unit is Ready.', keyed: true },
    retire: { title: 'Retire Production Unit', save: 'Retire Unit', success: 'Production unit retired.' },
};
const dates = new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeZone: 'Asia/Manila' });
const timestamps = new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Manila' });

function date(value) {
    return value ? dates.format(new Date(value + 'T00:00:00+08:00')) : '—';
}

function isReadiness(mode) {
    return mode === 'ready' || mode === 'hold';
}

function isDamage(mode) {
    return mode === 'reportDamage' || mode === 'clearDamage';
}

function title(value) {
    if (value === 'not_ready') return 'Not Ready';
    return value ? value.charAt(0).toUpperCase() + value.slice(1) : '—';
}

function node(tag, text = '', className = '') {
    const element = document.createElement(tag);
    element.textContent = text;
    element.className = className;
    return element;
}

function button(label, action, primary = false) {
    const element = node('button', label, 'workspace-button' + (primary ? '' : ' workspace-button-secondary'));
    element.type = 'button';
    element.addEventListener('click', action);
    return element;
}

function badge(value) {
    const element = node('span', title(value), 'inventory-badge site-badge');
    element.dataset.status = value;
    return element;
}

function facts(container, rows) {
    container.replaceChildren(...rows.map(([name, value, className]) => {
        const item = node('div', '', className);
        const detail = node('dd');
        detail.append(value ?? '—');
        item.append(node('dt', name), detail);
        return item;
    }));
}

function table(headers, entries, name) {
    const result = node('table', '', 'inventory-table');
    result.setAttribute('aria-label', name);
    result.setAttribute('role', 'table');
    const head = result.createTHead();
    head.setAttribute('role', 'rowgroup');
    const heading = head.insertRow();
    heading.setAttribute('role', 'row');
    headers.forEach(text => {
        const cell = node('th', text);
        cell.scope = 'col';
        cell.setAttribute('role', 'columnheader');
        heading.append(cell);
    });
    const body = result.createTBody();
    body.setAttribute('role', 'rowgroup');
    entries.forEach(entry => {
        const row = body.insertRow();
        row.setAttribute('role', 'row');
        entry.forEach((value, index) => {
            const cell = node(index ? 'td' : 'th');
            cell.setAttribute('role', index ? 'cell' : 'rowheader');
            if (!index) cell.scope = 'row';
            if (index && headers[index] !== 'Actions') {
                const label = node('span', headers[index], 'inventory-mobile-label');
                label.setAttribute('aria-hidden', 'true');
                cell.append(label);
            }
            cell.append(value ?? '—');
            row.append(cell);
        });
    });
    return result;
}

function pageControls(container, result, changePage, name) {
    if (!result.prev_page_url && !result.next_page_url) return;
    const pages = node('nav', '', 'inventory-table-footer');
    pages.setAttribute('aria-label', name);
    const page = result.current_page;
    if (result.prev_page_url) pages.append(button('Previous', () => changePage(page - 1)));
    pages.append(node('span', 'Page ' + page));
    if (result.next_page_url) pages.append(button('Next', () => changePage(page + 1)));
    container.append(pages);
}

class RequestFailure extends Error {
    constructor(status, errors = {}) {
        super({
            401: 'Your session expired. Sign in again and return to this workspace.',
            403: 'Your role or assignment does not permit this action.',
            404: 'This record is unavailable to your account.',
            419: 'Your session expired. Sign in again before retrying.',
            422: 'Review the information before submitting again.',
            429: 'Too many requests. Wait a moment and try again.',
        }[status] ?? 'Records could not be loaded. Check your connection and try again.');
        this.status = status;
        this.errors = errors;
    }
}

async function read(path, query = {}) {
    const url = new URL(path, location.origin);
    url.search = new URLSearchParams({ workspace: '1', ...query });
    const response = await fetch(url, {
        cache: 'no-store', headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(20000),
    });
    if (!response.ok) throw new RequestFailure(response.status);
    const result = await response.json();
    if (!Array.isArray(result.data)) throw new RequestFailure();
    return result;
}

function readError(error) {
    return error instanceof RequestFailure ? error.message : new RequestFailure().message;
}

function initialize(root) {
    const routes = JSON.parse(root.dataset.sitesUnits);
    const get = key => root.querySelector('[data-' + key + ']');
    const state = get('site-state');
    const selector = get('site-select');
    const filter = get('unit-filters');
    const editor = get('site-editor');
    const details = get('unit-detail');
    const damageHistory = get('damage-history');
    const form = get('site-form');
    const dimensions = setupDimensions(get('editor-dimensions'));
    const errors = form.querySelector('[role="alert"]');
    const tabs = [...root.querySelectorAll('[data-site-view]')];
    let access;
    let sites = [];
    let site;
    let section;
    let currentRequest = 0;
    let historyRequest = 0;
    let damageRequest = 0;
    let detail;
    let detailTrigger;
    let editorTrigger;
    let operation;
    let pending;
    let busy = false;
    let reconciled = false;

    function path(action, selected = site, unit = null) {
        return routes[isReadiness(action) ? 'readiness' : action].replace('SITE_ID', selected?.id ?? '').replace('UNIT_ID', unit?.id ?? '');
    }

    function address(view, selected) {
        const url = new URL(location.href);
        url.searchParams.set('section', view);
        if (selected) url.searchParams.set('site', selected.id);
        else url.searchParams.delete('site');
        return url;
    }

    async function loadSites() {
        access = await read(routes.sites);
        sites = [...access.data];
        let page = access;
        while (page.next_page_url) {
            page = await read(routes.sites, { page: page.current_page + 1 });
            sites.push(...page.data);
        }
    }

    async function loadWorkspace() {
        state.textContent = 'Loading project sites…';
        get('site-controls').hidden = true;
        get('site-reload').hidden = true;
        get('readiness-view').hidden = true;
        get('unit-view').hidden = true;
        try {
            await loadSites();
            const query = new URLSearchParams(location.search);
            site = sites.find(candidate => candidate.id === query.get('site')) ?? sites[0];
            section = query.get('section') === 'units' ? 'units' : 'readiness';
            if (!site) {
                state.textContent = 'No project sites have been registered yet. Contact your assigned Field Officer.';
                return;
            }
            selector.replaceChildren(...sites.map(option => new Option(option.name, option.id)));
            selector.value = site.id;
            get('site-controls').hidden = false;
            await loadView();
        } catch (error) {
            state.textContent = readError(error);
            get('site-reload').hidden = false;
        }
    }

    async function loadView(page = 1) {
        const request = ++currentRequest;
        damageRequest++;
        damageHistory.open = false;
        get('damage-rows').replaceChildren();
        const selected = site;
        const readiness = section === 'readiness';
        window.history.replaceState(null, '', address(section, selected));
        tabs.forEach(tab => {
            tab.href = address(tab.dataset.siteView, selected);
            if (tab.dataset.siteView === section) tab.setAttribute('aria-current', 'page');
            else tab.removeAttribute('aria-current');
        });
        get('site-reload').hidden = true;
        state.textContent = '';
        get('readiness-view').hidden = !readiness;
        get('unit-view').hidden = readiness;
        if (readiness) {
            renderReadiness(selected);
            get('installation-history').hidden = true;
        } else {
            get('unit-site').textContent = selected.name + ' · ' + title(condition(selected));
            get('register-unit').hidden = !access.register_unit;
            get('unit-counts').replaceChildren();
            get('unit-rows').replaceChildren(node('p', 'Loading production units…', 'inventory-empty'));
        }
        try {
            const query = readiness ? { page } : { ...Object.fromEntries(new FormData(filter)), page };
            const result = await read(path(readiness ? 'installations' : 'units', selected), query);
            if (request !== currentRequest) return;
            state.textContent = '';
            if (readiness) renderInstallationHistory(result);
            else renderUnits(result);
        } catch (error) {
            if (request !== currentRequest) return;
            state.textContent = readError(error);
            if (!readiness) get('unit-rows').replaceChildren();
            get('site-reload').hidden = false;
        }
    }

    function condition(selected) {
        return selected.damaged ? 'damaged' : selected.production_ready ? 'ready' : 'not_ready';
    }

    function renderReadiness(selected) {
        get('readiness-site').textContent = selected.name;
        facts(get('readiness-facts'), [['Site condition', badge(condition(selected))]]);
        get('readiness-guidance').textContent = selected.damaged
            ? 'Clear the damage, verify site readiness and inspect the units again before stocking.'
            : selected.production_ready
                ? 'Stocking requires an available unit with a Ready inspection.'
                : 'The assigned Field Officer must verify this site before a new cycle can start or an existing cycle can be registered.';
        const controls = get('readiness-actions');
        controls.replaceChildren();
        if (access.verify_readiness && !selected.damaged) {
            const mode = selected.production_ready ? 'hold' : 'ready';
            controls.append(button(actions[mode].title, event => openEditor(mode, event.currentTarget), true));
        }
        damageHistory.hidden = !access.damage_history;
        if (access.manage_damage) {
            const mode = selected.damaged ? 'clearDamage' : 'reportDamage';
            controls.append(button(actions[mode].title, event => openEditor(mode, event.currentTarget), selected.damaged));
        }
    }

    function issueLink(issue = null) {
        const url = new URL(location.pathname, location.origin);
        url.searchParams.set('tab', 'issues');
        if (issue) url.searchParams.set('issue', issue.issue_id);
        const link = node('a', issue ? issue.issue_title : 'Open Issues', issue ? 'admin-record-name' : 'workspace-button workspace-button-secondary');
        link.href = url;
        return link;
    }

    async function loadDamageHistory(page = 1) {
        const request = ++damageRequest;
        const rows = get('damage-rows');
        rows.replaceChildren(node('p', 'Loading damage history…', 'inventory-empty'));
        try {
            const result = await read(path('damage'), { page });
            if (request !== damageRequest) return;
            rows.replaceChildren(result.data.length ? table(
                ['Linked issue', 'Incident date', 'Damage findings', 'Clearance inspection'],
                result.data.map(report => {
                    const findings = node('div', report.recorder_name);
                    findings.append(expand('Read findings', report.findings));
                    const clearance = node('div', report.cleared_at ? date(report.cleared_on) : 'Awaiting clearance');
                    if (report.cleared_at) {
                        clearance.append(node('small', report.inspector_name), expand('Read clearance findings', report.clearance_findings));
                    }
                    return [issueLink(report), date(report.incident_on), findings, clearance];
                }), 'Site damage history',
            ) : node('p', 'No damage has been reported for this site.', 'inventory-empty'));
            pageControls(rows, result, loadDamageHistory, 'Damage history pages');
        } catch (error) {
            if (request !== damageRequest) return;
            rows.replaceChildren(node('p', readError(error), 'inventory-empty'), button('Reload history', () => loadDamageHistory(page)));
        }
    }

    async function loadDamageForm(page = 1) {
        const current = operation;
        const reporting = current.mode === 'reportDamage';
        const status = get('damage-state');
        current.waiting = true;
        updateEditor();
        status.hidden = false;
        status.textContent = reporting ? 'Loading linked issues…' : 'Loading the open damage report…';
        try {
            const result = reporting
                ? await read(path('damageIssues', current.selected), { page })
                : await read(path('damage', current.selected), { open: 1 });
            if (operation !== current || !editor.open) return;
            if (!result.data.length) {
                status.textContent = reporting
                    ? 'There are no unused issues linked to this site. In Issues, choose Report issue and select this site under Related project record.'
                    : 'This report has already been cleared. Close this window and reload the site.';
                if (reporting) status.append(issueLink());
                else await refresh();
                return;
            }
            if (reporting) {
                const select = form.elements.issue_id;
                select.replaceChildren(new Option('Select an issue', ''), ...result.data.map(issue => {
                    const option = new Option(date(issue.incident_on) + ' · ' + issue.title, issue.id);
                    option.dataset.incident = issue.incident_on;
                    return option;
                }));
                form.elements.incident_on.value = '';
                const pages = get('damage-pages');
                pages.replaceChildren();
                pageControls(pages, result, loadDamageForm, 'Linked issue pages');
                status.textContent = 'Choose the issue that describes this incident. Each issue can be used once.';
            } else {
                const report = result.data[0];
                form.elements.damage_id.value = report.id;
                form.elements.clearance_date.min = report.incident_on;
                status.replaceChildren(node('strong', report.issue_title + ' · ' + date(report.incident_on)), node('p', report.findings));
            }
            current.waiting = false;
            updateEditor();
        } catch (error) {
            if (operation !== current || !editor.open) return;
            status.replaceChildren(node('p', readError(error)), button('Try again', () => loadDamageForm(page)));
        }
    }

    function renderInstallationHistory(page) {
        if (!page.data.length) return;
        const rows = get('installation-rows');
        get('installation-history').hidden = false;
        rows.replaceChildren(table(
            ['Actual Event Date', 'Installation Event', 'Authorized Recorder', 'Recording Capacity'],
            page.data.map(event => {
                const capacity = node('div', event.covered_role ? 'Secretary fallback' : 'Direct recording');
                if (event.fallback_reason) capacity.append(expand('Fallback reason', event.fallback_reason));
                return [date(event.event_on), badge(event.completed_on ? 'completed' : 'started'), event.recorder_name, capacity];
            }), 'Installation history',
        ));
        pageControls(rows, page, loadView, 'Installation history pages');
    }

    function renderUnits(page) {
        const { total, planned, ready, inactive } = page.unit_counts;
        facts(get('unit-counts'), [['Total Units', total], ['Ready', ready], ['Planned', planned], ['Inactive', inactive]]);
        const rows = get('unit-rows');
        rows.replaceChildren(page.data.length ? table(
            ['Unit Label', 'Unit Type', 'Project Site', 'Current Status', 'Latest Inspection', 'Actions'],
            page.data.map(unit => {
                const status = node('div', '', 'inventory-flags');
                status.append(badge(unit.status));
                if (unit.growing_cycle) status.append(node('span', 'Growing cycle', 'inventory-badge'));
                const commands = unitActions(unit);
                commands.prepend(button('View Details', event => openDetail(unit, event.currentTarget)));
                if (access.inspection_history) {
                    commands.append(button('View Inspection History', event => openDetail(unit, event.currentTarget, true)));
                }
                return [unit.label, title(unit.unit_type), site.name, status, unit.inspected_on ? date(unit.inspected_on) : 'No inspection yet', commands];
            }), 'Production units',
        ) : node('p', total ? 'No units match the selected filters.' : 'No production units have been registered at this site.', 'inventory-empty'));
        pageControls(rows, page, loadView, 'Production unit pages');
    }

    function unitActions(unit) {
        const commands = node('div', '', 'inventory-actions');
        if (!access.inspect_unit) return commands;
        if (unit.status === 'inactive') {
            if (site.damaged) commands.append(node('small', 'Clear site damage before reactivation.'));
            else commands.append(button('Reactivate Unit', event => openEditor('reactivate', event.currentTarget, unit), true));
            return commands;
        }
        if (site.damaged) commands.append(node('small', 'Ready inspection blocked by site damage.'));
        else commands.append(button('Conduct Inspection', event => openEditor('inspect', event.currentTarget, unit), true));
        commands.append(button('Retire Unit', event => openEditor('retire', event.currentTarget, unit)));
        return commands;
    }

    function openDetail(unit, trigger, historyFirst = false) {
        detail = unit;
        detailTrigger = trigger;
        get('detail-success').hidden = true;
        renderDetail();
        details.showModal();
        details.querySelector('h2').focus();
        if (historyFirst) get('inspection-history').scrollIntoView({ block: 'nearest' });
    }

    function renderDetail() {
        details.querySelector('h2').textContent = detail.label;
        get('detail-site').textContent = root.dataset.projectName + ' · ' + site.name;
        facts(get('detail-facts'), [
            ['Unit Dimensions', detail.dimension_summary ?? 'Unavailable'],
            ['Unit type', title(detail.unit_type)], ['Site condition', badge(condition(site))],
            ['Current unit status', badge(detail.status)], ['Latest inspection', detail.inspected_on ? date(detail.inspected_on) : 'No inspection yet'],
            ...(detail.growing_cycle ? [['Production cycle', 'Growing']] : []),
        ]);
        get('detail-actions').replaceChildren(unitActions(detail));
        get('inspection-history').hidden = !access.inspection_history;
        if (access.inspection_history) loadInspectionHistory();
    }

    async function loadInspectionHistory(page = 1) {
        const request = ++historyRequest;
        const rows = get('inspection-rows');
        rows.replaceChildren(node('p', 'Loading inspections…', 'inventory-empty'));
        try {
            const result = await read(path('inspections', site, detail), { page });
            if (request !== historyRequest) return;
            rows.replaceChildren(result.data.length ? table(
                ['Inspection Date', 'Inspecting Field Officer', 'Inspection Findings', 'Resulting Status', 'Submitted (PH)'],
                result.data.map(row => [
                    date(row.inspected_on), row.inspector_name, expand('Read findings', row.findings), badge(row.status),
                    row.submitted_at ? timestamps.format(new Date(row.submitted_at)) : '—',
                ]), 'Inspection history',
            ) : node('p', 'No inspections have been recorded for this unit.', 'inventory-empty'));
            pageControls(rows, result, loadInspectionHistory, 'Inspection history pages');
        } catch (error) {
            if (request !== historyRequest) return;
            rows.replaceChildren(node('p', readError(error), 'inventory-empty'), button('Reload inspections', () => loadInspectionHistory(page)));
        }
    }

    function expand(summary, text) {
        const element = node('details', '', 'site-record-detail');
        element.append(node('summary', summary), node('p', text));
        return element;
    }

    function openEditor(mode, trigger, unit = null) {
        if (pending) {
            resumeEditor(trigger);
            return;
        }
        const damage = isDamage(mode);
        operation = { mode, selected: site, unit, waiting: damage };
        editorTrigger = trigger;
        reconciled = false;
        form.reset();
        clearError();
        get('site-success').hidden = true;
        get('detail-success').hidden = true;
        get('damage-state').hidden = true;
        get('damage-pages').replaceChildren();
        form.elements.issue_id.replaceChildren();
        const registering = mode === 'register';
        const readiness = isReadiness(mode);
        const retiring = mode === 'retire';
        const reactivating = mode === 'reactivate';
        const fieldsets = {
            readiness,
            registration: registering,
            dimensions: !damage && !readiness && !retiring,
            inspection: !damage && !readiness && !registering,
        };
        Object.entries(fieldsets).forEach(([key, visible]) => { get('editor-' + key).hidden = !visible; });
        dimensions(access.dimension_methods ?? [], unit);
        editor.classList.toggle('inventory-drawer', registering || reactivating || mode === 'inspect');
        editor.querySelector('h2').textContent = actions[mode].title;
        get('editor-inspection-date').textContent = reactivating ? 'New inspection date'
            : retiring ? 'Effective inspection date' : 'Actual inspection date';
        get('editor-findings').textContent = reactivating ? 'Inspection findings and reason for reactivation'
            : retiring ? 'Findings and retirement justification' : 'Inspection findings';
        get('editor-confirm').textContent = reactivating
            ? 'Reactivating this unit confirms that it has been inspected and is ready for production.'
            : retiring ? 'I confirm this unit should be retired.' : 'I confirm that I inspected this unit and found it suitable for stocking.';
        form.elements.inspected_on.min = unit?.inspected_on ?? '0001-01-01';
        form.elements.unit_type.replaceChildren(...access.unit_types.map(type => new Option(title(type), type)));
        facts(get('editor-facts'), [
            ['Project site', site.name], ['Site condition', badge(condition(site))],
            ...(readiness ? [['Field Officer', root.dataset.actor]] : []),
            ...(registering ? [['Commodity', root.dataset.commodity || '—'], ['Production system', root.dataset.system], ['Initial status', badge('planned')]] : []),
            ...(unit ? [
                ['Production unit', unit.label], ['Unit type', title(unit.unit_type)], ['Current unit status', badge(unit.status)],
                ['Resulting status', badge(retiring ? 'inactive' : 'ready')], ['Inspecting Field Officer', root.dataset.actor],
            ] : []),
            ...(reactivating ? [
                ['Last inspection date', date(unit.inspected_on)],
                ['Previous retirement findings', unit.retirement_findings || 'No findings recorded.', 'site-retirement-findings'],
            ] : []),
        ]);
        const notice = get('editor-notice');
        const warning = retiring || mode === 'reportDamage';
        notice.classList.toggle('inventory-warning', warning);
        notice.classList.toggle('inventory-info', !warning);
        notice.textContent = damage ? actions[mode].notice
            : mode === 'ready' ? 'Confirm the site is suitable for production. Each unit still needs its own inspection.'
            : mode === 'hold' ? 'This blocks new stocking and cycle registration. Existing cycles and harvests remain accessible.'
            : registering ? 'New production units require inspection before they can be used for stocking.'
            : retiring ? 'Retiring this unit blocks stocking until reinspection and reactivation. Existing production and inspection records will be preserved.'
                : reactivating ? 'Existing cycles and history will be preserved. Stocking restrictions still apply.'
                : 'Save this inspection to mark the unit Ready.';
        updateEditor();
        editor.showModal();
        editor.scrollTop = 0;
        editor.querySelector('h2').focus();
        if (damage) loadDamageForm();
    }

    function updateEditor() {
        const verifyFirst = pending && !actions[operation.mode].keyed;
        get('editor-damage').hidden = operation.mode !== 'reportDamage' || operation.waiting;
        get('editor-clearance').hidden = operation.mode !== 'clearDamage' || operation.waiting;
        get('editor-notice').hidden = operation.waiting || reconciled;
        form.querySelectorAll('fieldset').forEach(fields => { fields.disabled = fields.hidden || operation.waiting || Boolean(pending) || reconciled; });
        const submit = get('submit-site');
        submit.disabled = busy || operation.waiting || Boolean(verifyFirst) || reconciled;
        submit.hidden = submit.disabled && !busy;
        submit.textContent = busy ? 'Working…' : pending ? 'Retry Same Inspection' : actions[operation.mode].save;
        get('reconcile-write').hidden = !verifyFirst;
        get('reconcile-write').disabled = busy;
        get('close-editor').disabled = busy;
        get('close-editor').textContent = operation.waiting || reconciled ? 'Close' : 'Cancel';
        get('site-pending').hidden = !pending;
    }

    function resumeEditor(trigger) {
        if (!pending || editor.open) return;
        editorTrigger = trigger;
        editor.showModal();
        errors.focus();
    }

    function clearError() {
        errors.hidden = true;
        form.querySelectorAll('[aria-invalid]').forEach(field => {
            field.removeAttribute('aria-invalid');
            field.removeAttribute('aria-describedby');
        });
    }

    function feedback(message, validation = {}) {
        errors.replaceChildren(node('strong', message));
        Object.entries(validation).forEach(([name, messages]) => {
            const field = form.elements.namedItem(actions[operation.mode].fields?.[name] ?? name);
            if (field && !field.disabled) {
                field.setAttribute('aria-invalid', 'true');
                field.setAttribute('aria-describedby', errors.id);
            }
            messages.forEach(text => errors.append(node('p', text)));
        });
        errors.hidden = false;
        errors.focus();
    }

    async function submit(event) {
        event.preventDefault();
        if (busy || operation.waiting || reconciled || (pending && !actions[operation.mode].keyed)) return;
        const { mode, selected, unit } = operation;
        clearError();
        if (!pending) {
            const data = Object.fromEntries(new FormData(form));
            if (!data.dimension_kind) delete data.dimension_kind;
            if (data.depth_m === '') delete data.depth_m;
            delete data._token;
            for (const [key, field] of Object.entries(actions[mode].fields ?? {})) {
                data[key] = data[field];
                delete data[field];
            }
            if (isReadiness(mode)) {
                data.ready = mode === 'ready';
                data.readiness_version = selected.readiness_version;
                data.findings = data.site_findings;
                delete data.site_findings;
            }
            if (mode === 'reactivate') {
                data.inspection_count = unit.inspection_count;
                data.clearance_count = unit.clearance_count;
            }
            if (actions[mode].keyed) {
                if (!globalThis.crypto?.randomUUID) {
                    feedback('Open AssocMap over HTTPS or localhost to submit an inspection.');
                    return;
                }
                data.operation_key = crypto.randomUUID();
            }
            pending = { data, uncertain: false };
        }
        busy = true;
        updateEditor();
        let success = false;
        try {
            const response = await fetch(path(mode, selected, unit), {
                method: 'POST',
                body: JSON.stringify(pending.data),
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value },
                cache: 'no-store',
                signal: AbortSignal.timeout(20000),
            });
            const noContent = mode === 'retire' || mode === 'clearDamage' || isReadiness(mode);
            if (noContent ? response.status === 204 : response.status === 201 && (await response.json()).id) {
                pending = null;
                success = true;
            } else if (!response.ok && response.status < 500) {
                const error = new RequestFailure(response.status, response.status === 422 ? (await response.json()).errors : {});
                if ((isReadiness(mode) && error.errors?.readiness_version) || (isDamage(mode) && error.errors?.site)) {
                    reconciled = true;
                    await refresh();
                }
                if (!pending.uncertain) pending = null;
                updateEditor();
                feedback(pending ? 'Inspection still unconfirmed. ' + error.message : error.message, error.errors);
            } else {
                throw new RequestFailure(response.status);
            }
        } catch {
            pending.uncertain = true;
            feedback(actions[mode].keyed
                ? 'Save unconfirmed. Retry to send the same inspection values and operation key.'
                : 'Save unconfirmed. Check current records before trying again.');
        } finally {
            busy = false;
            updateEditor();
        }
        if (success) {
            editor.close();
            await refresh();
            const message = details.open ? get('detail-success') : get('site-success');
            message.textContent = actions[mode].success;
            message.hidden = false;
            if (details.open) details.querySelector('h2').focus();
            else selector.focus();
        }
    }

    async function reconcile() {
        if (busy || !pending) return;
        busy = true;
        updateEditor();
        try {
            const { mode, selected, unit } = operation;
            const { data } = pending;
            await loadSites();
            if (isDamage(mode)) {
                pending = null;
                reconciled = true;
                await refresh(false);
                feedback('Site records refreshed. Close this window and check Damage History before submitting another report or clearance.');
                return;
            }
            const available = sites.some(candidate => candidate.id === selected.id);
            let recorded = false;
            if (available && isReadiness(mode)) {
                const current = sites.find(candidate => candidate.id === selected.id);
                recorded = !current.damaged && current.production_ready === data.ready;
            } else if (available && mode === 'register') {
                const label = data.label.trim().replace(/\s+/g, ' ').toLowerCase();
                const result = await read(path('units', selected), { q: label });
                recorded = result.data.some(candidate => candidate.label.toLowerCase() === label);
                let page = result;
                while (!recorded && page.next_page_url) {
                    page = await read(path('units', selected), { q: label, page: page.current_page + 1 });
                    recorded = page.data.some(candidate => candidate.label.toLowerCase() === label);
                }
            } else if (available && mode === 'retire') {
                const result = await read(path('units', selected, unit), { unit: unit.id });
                recorded = result.data[0]?.status === 'inactive';
            }
            const allowed = { ready: access.verify_readiness, hold: access.verify_readiness,
                register: access.register_unit, retire: access.inspect_unit }[mode];
            pending = null;
            reconciled = isReadiness(mode) || recorded || !available || !allowed;
            feedback(recorded ? 'Current records already show this change. Review the refreshed workspace.'
                : reconciled ? 'This action is no longer available. Review the current site records.'
                    : 'No matching change is visible in current records. Review the retained values before submitting again.');
            await refresh(false);
        } catch (error) {
            feedback('Save still unconfirmed. ' + readError(error));
        } finally {
            busy = false;
            updateEditor();
        }
    }

    async function refresh(reloadSites = true) {
        try {
            if (reloadSites) await loadSites();
            site = sites.find(candidate => candidate.id === site?.id) ?? sites[0];
            if (!site) {
                await loadWorkspace();
                return;
            }
            selector.replaceChildren(...sites.map(option => new Option(option.name, option.id)));
            selector.value = site.id;
            await loadView();
            if (details.open) {
                const result = await read(path('units', site, detail), { unit: detail.id });
                detail = result.data[0];
                if (detail) renderDetail();
                else details.close();
            }
        } catch (error) {
            state.textContent = readError(error);
            get('site-reload').hidden = false;
        }
    }

    tabs.forEach(tab => tab.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        section = tab.dataset.siteView;
        loadView();
    }));
    selector.addEventListener('change', () => {
        site = sites.find(candidate => candidate.id === selector.value);
        filter.reset();
        get('site-success').hidden = true;
        loadView();
    });
    filter.addEventListener('submit', event => { event.preventDefault(); loadView(); });
    damageHistory.addEventListener('toggle', () => {
        if (damageHistory.open && access.damage_history) loadDamageHistory();
    });
    form.elements.issue_id.addEventListener('change', event => {
        form.elements.incident_on.value = event.target.selectedOptions[0]?.dataset.incident ?? '';
    });
    get('site-reload').addEventListener('click', loadWorkspace);
    get('register-unit').addEventListener('click', event => openEditor('register', event.currentTarget));
    get('close-detail').addEventListener('click', () => details.close());
    details.addEventListener('close', () => {
        historyRequest++;
        if (detailTrigger?.isConnected) detailTrigger.focus();
        else selector.focus();
    });
    form.addEventListener('submit', submit);
    get('close-editor').addEventListener('click', () => editor.close());
    get('reconcile-write').addEventListener('click', reconcile);
    get('site-resume').addEventListener('click', event => resumeEditor(event.currentTarget));
    editor.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    editor.addEventListener('close', () => {
        if (editorTrigger?.isConnected && !editorTrigger.hidden) editorTrigger.focus();
        else if (details.open) details.querySelector('h2').focus();
        else selector.focus();
    });
    window.addEventListener('beforeunload', event => {
        if (pending) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    loadWorkspace();
}

const workspace = document.querySelector('[data-sites-units]');
if (workspace) initialize(workspace);
