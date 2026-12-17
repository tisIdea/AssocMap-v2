import { initAssociationEstablishment } from './association-establishment';

const form = document.querySelector('[data-roster-selection]');

if (form) {
    form.addEventListener('submit', () => {
        const selectedRows = (selector) => Array.from(
            form.querySelectorAll(selector),
            (input) => Number(input.value),
        );
        const president = form.querySelector('[data-president-row]')?.value;

        form.elements.namedItem('selection').value = JSON.stringify({
            approved_rows: selectedRows('[data-approve-row]:checked'),
            reviewed_rows: selectedRows('[data-review-row]:checked'),
            president_row: president ? Number(president) : null,
        });
    });
}

initAssociationEstablishment();
