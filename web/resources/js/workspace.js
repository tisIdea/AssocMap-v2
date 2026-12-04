const toggle = document.querySelector('.workspace-menu-button');
const drawer = document.getElementById('workspace-navigation');

if (toggle && drawer) {
    const narrow = window.matchMedia('(max-width: 56rem)');
    const close = drawer.querySelector('.workspace-drawer-close');
    const scrim = document.querySelector('.workspace-scrim');
    const background = document.querySelectorAll('.workspace-topbar, .workspace-main, .workspace-skip-link');
    document.body.classList.add('workspace-drawer-ready');

    function showDrawer(open) {
        const modal = narrow.matches && open;
        drawer.hidden = !open;
        close.hidden = !modal;
        scrim.hidden = !modal;
        toggle.setAttribute('aria-expanded', String(modal));
        document.body.classList.toggle('workspace-drawer-open', modal);
        background.forEach((element) => { element.inert = modal; });
        if (modal) {
            drawer.setAttribute('role', 'dialog');
            drawer.setAttribute('aria-modal', 'true');
            close.focus();
        } else {
            drawer.removeAttribute('role');
            drawer.removeAttribute('aria-modal');
        }
    }

    function closeDrawer() {
        showDrawer(false);
        toggle.focus();
    }

    function adaptDrawer() {
        const hadFocus = drawer.contains(document.activeElement);
        toggle.hidden = !narrow.matches;
        showDrawer(!narrow.matches);
        if (narrow.matches && hadFocus) toggle.focus();
    }

    toggle.addEventListener('click', () => showDrawer(true));
    close.addEventListener('click', closeDrawer);
    scrim.addEventListener('click', closeDrawer);
    drawer.addEventListener('keydown', (event) => {
        if (!narrow.matches) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeDrawer();
        }
        if (event.key !== 'Tab') return;
        const links = drawer.querySelectorAll('a, button:not([hidden])');
        const first = links[0];
        const last = links[links.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });
    narrow.addEventListener('change', adaptDrawer);
    adaptDrawer();
}
