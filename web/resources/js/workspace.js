(() => {
    const button = document.querySelector('.workspace-menu-button');
    const navigation = document.getElementById('workspace-navigation');
    if (!button || !navigation) return;

    const narrowScreen = window.matchMedia('(max-width: 56rem)');

    function setNavigation(open) {
        navigation.hidden = !open;
        button.setAttribute('aria-expanded', String(open));
    }

    function adaptNavigation() {
        button.hidden = !narrowScreen.matches;
        setNavigation(!narrowScreen.matches);
    }

    button.addEventListener('click', () => {
        const open = navigation.hidden;
        setNavigation(open);
        if (open) navigation.querySelector('nav a')?.focus();
    });
    navigation.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !narrowScreen.matches) return;
        setNavigation(false);
        button.focus();
    });
    narrowScreen.addEventListener('change', adaptNavigation);
    adaptNavigation();
})();
