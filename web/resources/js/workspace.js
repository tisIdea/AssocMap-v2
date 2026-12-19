import './project-intake';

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
    const groups = [...drawer.querySelectorAll('.workspace-nav-group')];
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

    async function refresh() {
        try {
            const response = await fetch(navigation.dataset.navBadgeUrl, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal: AbortSignal.timeout(10_000),
            });
            if (response.status === 401 || response.status === 403) {
                showCounts({});
                return;
            }
            if (response.ok) showCounts(await response.json());
        } catch {
            // Keep the last successful count if the network is temporarily unavailable.
        }
        window.setTimeout(refresh, 45_000);
    }

    refresh();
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
