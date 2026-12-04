// Switches the language shown on policy pages.
const languageButtons = document.querySelectorAll('[data-policy-language]');
const languagePanels = document.querySelectorAll('[data-policy-content]');

languageButtons.forEach(button => button.addEventListener('click', () => {
    languageButtons.forEach(option => option.setAttribute('aria-pressed', String(option === button)));
    languagePanels.forEach(panel => { panel.hidden = panel.dataset.policyContent !== button.dataset.policyLanguage; });
}));
