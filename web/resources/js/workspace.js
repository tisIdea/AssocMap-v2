import './project-intake';
import './account-link';

const sidebarPreferenceKey = 'assocmap.workspace.sidebar';

function prefersCollapsedSidebar() {
    try {
        return localStorage.getItem(sidebarPreferenceKey) === 'collapsed';
    } catch {
        return false;
    }
}

function saveSidebarPreference(collapsed) {
    try {
        localStorage.setItem(sidebarPreferenceKey, collapsed ? 'collapsed' : 'expanded');
    } catch {
        // Keep the current layout even if it cannot be saved.
    }
}

function setUpSidebarRail(railToggle, drawer, narrow) {
    const groups = [...drawer.querySelectorAll('details.workspace-nav-group')];
    let expandedGroups = null;
    let prefersRail = prefersCollapsedSidebar();

    function updateGroupExpansion(rail) {
        if (rail === (expandedGroups !== null)) return;
        if (rail) {
            expandedGroups = groups.map((group) => group.open);
            groups.forEach((group) => { group.open = true; });
            return;
        }

        groups.forEach((group, index) => { group.open = expandedGroups[index]; });
        expandedGroups = null;
    }

    function updateRail() {
        const rail = !narrow.matches && prefersRail;
        updateGroupExpansion(rail);
        document.body.classList.toggle('workspace-rail', rail);
        const label = rail ? 'Expand sidebar' : 'Collapse sidebar';
        railToggle.setAttribute('aria-expanded', String(!rail));
        railToggle.setAttribute('aria-label', label);
        railToggle.title = label;
    }

    railToggle.addEventListener('click', () => {
        prefersRail = !prefersRail;
        updateRail();
        saveSidebarPreference(prefersRail);
    });

    return updateRail;
}

function keepTabFocusInDrawer(event, drawer) {
    const controls = [...drawer.querySelectorAll('a[href], button:not([hidden]), summary')].filter((element) => {
        const closedGroup = element.closest('details:not([open])');
        return !closedGroup || element === closedGroup.firstElementChild;
    });
    const first = controls[0];
    const last = controls.at(-1);
    const [edge, destination] = event.shiftKey ? [first, last] : [last, first];
    if (document.activeElement !== edge) return;

    event.preventDefault();
    destination.focus();
}

function setUpMobileDrawer(toggle, drawer, narrow) {
    const close = drawer.querySelector('.workspace-drawer-close');
    const scrim = document.querySelector('.workspace-scrim');
    const background = document.querySelectorAll('.workspace-topbar, .workspace-main, .workspace-skip-link');

    function showDrawer(open) {
        const modal = narrow.matches && open;
        drawer.hidden = narrow.matches && !open;
        close.hidden = !modal;
        scrim.hidden = !modal;
        toggle.setAttribute('aria-expanded', String(modal));
        document.body.classList.toggle('workspace-drawer-open', modal);
        background.forEach((element) => { element.inert = modal; });
        if (!modal) {
            drawer.removeAttribute('role');
            drawer.removeAttribute('aria-modal');
            return;
        }

        drawer.setAttribute('role', 'dialog');
        drawer.setAttribute('aria-modal', 'true');
        close.focus();
    }

    function closeDrawer() {
        showDrawer(false);
        toggle.focus();
    }

    toggle.addEventListener('click', () => showDrawer(true));
    close.addEventListener('click', closeDrawer);
    scrim.addEventListener('click', closeDrawer);
    drawer.addEventListener('click', (event) => {
        if (narrow.matches && event.target.closest('a[href]')) closeDrawer();
    });
    drawer.addEventListener('keydown', (event) => {
        if (!narrow.matches) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeDrawer();
            return;
        }
        if (event.key === 'Tab') keepTabFocusInDrawer(event, drawer);
    });

    return showDrawer;
}

function restoreNavigationFocus(focused, drawer, hiddenToggle, visibleToggle) {
    const hiddenDrawerControl = drawer.contains(focused) && !focused.getClientRects().length;
    if (focused === hiddenToggle || hiddenDrawerControl) visibleToggle.focus();
}

function initWorkspaceNavigation() {
    const toggle = document.querySelector('.workspace-menu-button');
    const railToggle = document.querySelector('.workspace-rail-toggle');
    const drawer = document.getElementById('workspace-navigation');
    if (!drawer) return;
    if (!toggle || !railToggle) return;

    const narrow = window.matchMedia('(max-width: 56rem)');
    const updateRail = setUpSidebarRail(railToggle, drawer, narrow);
    const showDrawer = setUpMobileDrawer(toggle, drawer, narrow);
    document.body.classList.add('workspace-drawer-ready');

    function adaptLayout() {
        const focused = document.activeElement;
        const [hiddenToggle, visibleToggle] = narrow.matches ? [railToggle, toggle] : [toggle, railToggle];
        hiddenToggle.hidden = true;
        visibleToggle.hidden = false;
        showDrawer(false);
        updateRail();
        restoreNavigationFocus(focused, drawer, hiddenToggle, visibleToggle);
    }

    narrow.addEventListener('change', adaptLayout);
    adaptLayout();
    if (!narrow.matches) drawer.querySelector('[aria-current="page"]')?.scrollIntoView({ block: 'nearest' });
}

initWorkspaceNavigation();

function initNavigationBadges() {
    const navigation = document.querySelector('[data-nav-badge-url]');
    if (!navigation) return;
    const badges = navigation.querySelectorAll('[data-nav-badge]');
    const attention = document.querySelector('[data-other-attention-count]');

    function updateDashboard(requestCount) {
        if (!attention || !Number.isSafeInteger(requestCount)) return;
        const status = attention.querySelector('[data-attention-status]');
        const reviewNeeded = requestCount + Number(attention.dataset.otherAttentionCount) > 0;

        attention.querySelector('[data-account-request-count]').textContent = requestCount.toLocaleString('en-US');
        status.classList.toggle('dashboard-review-state', reviewNeeded);
        status.classList.toggle('dashboard-clear-state', !reviewNeeded);
        status.textContent = reviewNeeded ? 'Review needed' : 'All clear';
    }

    function showCounts(counts) {
        badges.forEach((badge) => {
            const count = counts[badge.dataset.navBadge];
            const visible = Number.isSafeInteger(count) && count > 0;
            const link = badge.closest('a');
            badge.hidden = !visible;
            badge.textContent = visible ? (count > 99 ? '99+' : String(count)) : '';
            link.setAttribute('aria-label', visible ? `${link.title}, ${count} pending` : link.title);
        });
        updateDashboard(counts.claims);
    }

    const interval = 45_000;
    let timer;
    let pending = false;
    let nextRefresh = 0;

    function schedule() {
        window.clearTimeout(timer);
        if (document.hidden || pending) return;
        timer = window.setTimeout(refresh, Math.max(0, nextRefresh - Date.now()));
    }

    async function refresh() {
        if (document.hidden || pending) return;
        pending = true;
        try {
            const response = await fetch(navigation.dataset.navBadgeUrl, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal: AbortSignal.timeout(10_000),
            });
            if (response.status === 401 || response.status === 403) {
                showCounts({});
                document.removeEventListener('visibilitychange', schedule);
                return;
            }
            if (response.ok) showCounts(await response.json());
        } catch {
            // Keep the last successful count if the network is temporarily unavailable.
        }
        pending = false;
        nextRefresh = Date.now() + interval;
        schedule();
    }

    if (attention?.hasAttribute('data-initial-claims')) {
        showCounts({ claims: Number(attention.dataset.initialClaims) });
        nextRefresh = Date.now() + interval;
    }
    document.addEventListener('visibilitychange', schedule);
    schedule();
}

initNavigationBadges();

function initAreaManagement() {
    const trigger = document.querySelector('[data-area-dialog-trigger]');
    const dialog = document.getElementById('admin-add-area');

    if (trigger && typeof dialog?.showModal === 'function') {
        trigger.setAttribute('aria-haspopup', 'dialog');
        trigger.setAttribute('aria-controls', dialog.id);
        trigger.addEventListener('click', (event) => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            dialog.showModal();
        });
        dialog.querySelector('[data-area-dialog-cancel]')?.addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => trigger.focus({ preventScroll: true }));

        if (dialog.hasAttribute('data-area-dialog-reopen')) {
            dialog.showModal();
            dialog.querySelector('[aria-invalid="true"]')?.focus();
        }
    }

    const inlineForm = document.getElementById('admin-area-inline');
    const inlineTrigger = document.querySelector('[data-area-inline-trigger]');
    if (inlineForm && inlineTrigger) {
        inlineTrigger.addEventListener('click', (event) => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            inlineForm.scrollIntoView({ block: 'nearest' });
            const field = inlineForm.querySelector('[aria-invalid="true"]') ?? inlineForm.querySelector('select');
            field?.focus();
        });
    }
}

initAreaManagement();

function initAssociationTabs() {
    const strip = document.querySelector('.field-association-tabs');
    if (!strip) return;

    const tabs = [...strip.querySelectorAll('[role="tab"]')];
    const selected = tabs.find((tab) => tab.getAttribute('aria-selected') === 'true');
    tabs.forEach((tab) => { tab.tabIndex = tab === selected ? 0 : -1; });
    if (selected) {
        const overflow = selected.getBoundingClientRect().right - strip.getBoundingClientRect().right;
        if (overflow > 0) strip.scrollLeft += overflow;
    }

    strip.addEventListener('keydown', (event) => {
        const index = tabs.indexOf(event.target);
        if (index === -1) return;

        if (event.key === ' ') {
            event.preventDefault();
            tabs[index].click();
            return;
        }

        const targetIndex = {
            ArrowLeft: (index + tabs.length - 1) % tabs.length,
            ArrowRight: (index + 1) % tabs.length,
            Home: 0,
            End: tabs.length - 1,
        }[event.key];
        if (typeof targetIndex !== 'number') return;

        event.preventDefault();
        tabs[index].tabIndex = -1;
        tabs[targetIndex].tabIndex = 0;
        tabs[targetIndex].focus();
    });
}

initAssociationTabs();

const directory = document.querySelector('[data-open-project]')?.closest('#workspace-content');
if (directory) {
    let pending;
    directory.addEventListener('click', async event => {
        const link = event.target.closest('a[data-open-project]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey
            || event.shiftKey || event.altKey || link.origin !== location.origin) return;

        event.preventDefault();
        pending?.abort();
        const controller = new AbortController();
        pending = controller;
        directory.setAttribute('aria-busy', 'true');
        const name = link.textContent;
        link.textContent = 'Opening project...';
        try {
            const response = await fetch(link.href, { signal: controller.signal, cache: 'no-store' });
            if (!response.ok || response.redirected) throw new Error('Project unavailable');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const content = page.querySelector('#workspace-content');
            if (!content?.querySelector('[data-project-folders]')) throw new Error('Missing project view');
            if (controller.signal.aborted) return;

            history.pushState({}, '', link.href);
            window.addEventListener('popstate', () => {
                if (location.pathname !== link.pathname) location.reload();
            });
            directory.replaceChildren(...content.childNodes);
            initAssociationTabs();
            directory.focus({ preventScroll: true });
            window.scrollTo(0, 0);
            if (directory.querySelector('[data-continuation]')) await import('./project-continuation');
        } catch {
            if (!controller.signal.aborted) location.assign(link.href);
        } finally {
            link.textContent = name;
            if (pending === controller) directory.removeAttribute('aria-busy');
        }
    });
}

function initTimeline(form) {
    const toggle = form.querySelector('[aria-controls="timeline-options"]');
    const options = form.querySelector('#timeline-options');
    const narrow = matchMedia('(max-width: 44rem)');
    function expand(open) {
        options.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
    }
    function resize() {
        toggle.hidden = !narrow.matches;
        expand(!narrow.matches);
    }
    toggle.addEventListener('click', () => expand(options.hidden));
    narrow.addEventListener('change', resize);
    resize();

    const { association, project, from, to } = form.elements;
    association?.addEventListener('change', () => {
        project.value = '';
        form.requestSubmit();
    });
    from.addEventListener('change', () => { to.min = from.value; });
    to.min = from.value;
}

document.querySelectorAll('.timeline-filters').forEach(initTimeline);

const verificationDialog = document.getElementById('verify-application');
verificationDialog?.addEventListener('close', () => {
    verificationDialog.querySelector('[name="verified"]').checked = false;
});

document.querySelectorAll('.account-requests form, [data-verification-form]').forEach((form) => {
    window.addEventListener('pageshow', () => {
        form.removeAttribute('aria-busy');
        if (form.hasAttribute('data-verification-form')) verificationDialog?.close();
        const button = form.querySelector('[data-submit-label]');
        if (button) {
            button.disabled = false;
            button.textContent = button.dataset.submitLabel;
        }
    });
    form.addEventListener('submit', (event) => {
        if (form.hasAttribute('aria-busy')) {
            event.preventDefault();
            return;
        }
        form.setAttribute('aria-busy', 'true');
        if (event.submitter) {
            event.submitter.dataset.submitLabel = event.submitter.textContent;
            event.submitter.disabled = true;
            event.submitter.textContent = form.hasAttribute('data-verification-form') ? 'Verifying...' : form.method === 'get' ? 'Loading?' : 'Submitting?';
        }
    });
});

document.querySelectorAll('.system-users .user-details').forEach(drawer => {
    drawer.addEventListener('close', () => {
        drawer.querySelectorAll('form').forEach(form => form.reset());
        drawer.querySelector('.user-recovery')?.removeAttribute('open');
        drawer.querySelector('.admin-area-dialog-body').scrollTop = 0;
    });
});

document.querySelector('.system-users, .member-dashboard, [data-application-review]')?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-user-open], [data-user-close]');
    if (!button) return;

    const current = button.closest('dialog');
    current?.close();
    if (!current?.matches('.user-details')) current?.querySelector('form')?.reset();
    if (button.dataset.userOpen) {
        const dialog = document.getElementById(button.dataset.userOpen);
        if (dialog.id === 'verify-application') {
            const form = dialog.closest('form');
            if (![...form.elements].filter(control => !dialog.contains(control)).every(control => control.reportValidity())) return;
            dialog.querySelector('[name="verified"]').checked = false;
        }
        dialog.showModal();
    }
});

const invalidProfileField = document.querySelector(':is(#association-description, #association-cover)[aria-invalid="true"]');
if (invalidProfileField) {
    invalidProfileField.closest('dialog')?.showModal();
    invalidProfileField.focus();
}

document.querySelectorAll('[data-cover-upload]').forEach(form => {
    const panel = form.closest('[data-association-cover]');
    const input = form.elements.cover;
    const preview = panel.querySelector('[data-cover-preview]');
    const original = preview.getAttribute('src');
    const cancel = form.querySelector('button[type="reset"]');
    const error = form.querySelector('#cover-error');
    const remove = panel.querySelector('details');
    let url;

    function restoreCover() {
        if (url) URL.revokeObjectURL(url);
        url = null;
        if (original) preview.src = original;
        else preview.removeAttribute('src');
        preview.hidden = !original;
        cancel.hidden = true;
        if (remove) remove.hidden = false;
        input.setCustomValidity('');
        input.removeAttribute('aria-invalid');
        error.textContent = '';
    }

    input.addEventListener('change', () => {
        restoreCover();
        const file = input.files[0];
        if (!file) return;
        cancel.hidden = false;
        if (remove) remove.hidden = true;
        if (file.size > 5 * 1024 * 1024 || !['image/jpeg', 'image/png'].includes(file.type)) {
            error.textContent = 'Choose a JPG or PNG no larger than 5 MB.';
            input.setCustomValidity(error.textContent);
            input.setAttribute('aria-invalid', 'true');
            return;
        }
        url = URL.createObjectURL(file);
        preview.src = url;
        preview.hidden = false;
    });
    form.addEventListener('reset', restoreCover);
    form.closest('dialog')?.addEventListener('close', () => form.reset());
});

document.querySelectorAll('[data-workflow-form]').forEach(form => {
    const dialog = form.querySelector('dialog');
    form.querySelector('[data-confirm-open]')?.addEventListener('click', () => {
        if (form.reportValidity()) dialog.showModal();
    });
    form.querySelector('[data-confirm-close]')?.addEventListener('click', () => dialog.close());
    form.addEventListener('submit', event => {
        if (form.ariaBusy === 'true' || (dialog && !dialog.open)) {
            event.preventDefault();
            return;
        }
        form.ariaBusy = 'true';
        const button = form.querySelector('[type="submit"], button:not([type])');
        button.disabled = true;
        const label = button.textContent;
        button.textContent = 'Saving...';
        window.addEventListener('pageshow', () => {
            form.removeAttribute('aria-busy');
            button.disabled = false;
            button.textContent = label;
            dialog?.close();
        }, { once: true });
    });
});

const attendance = document.querySelector('[data-attendance]');
if (attendance) {
    const applicants = [...attendance.querySelectorAll('input[type="checkbox"]')];
    const update = () => {
        const present = applicants.filter(input => input.checked).length;
        const changed = applicants.some(input => input.checked !== input.defaultChecked);
        document.querySelector('[data-finalize]').disabled = changed;
        attendance.querySelector('[data-attendance-summary]').textContent =
            present + ' present, ' + (applicants.length - present) + ' absent' +
            (changed ? ' - Save changes before finalizing.' : '');
    };
    attendance.addEventListener('change', update);
    update();
}
