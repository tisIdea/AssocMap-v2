import { initAssociationEstablishment } from './association-establishment';

const municipality = document.getElementById('municipality_id');
const barangay = document.getElementById('barangay_id');

if (municipality && barangay) {
    const groups = barangay.querySelectorAll('optgroup[data-municipality]');
    const filterBarangays = () => {
        const selectedGroup = barangay.selectedOptions[0]?.closest('optgroup');
        if (selectedGroup && selectedGroup.dataset.municipality !== municipality.value) {
            barangay.value = '';
        }

        for (const group of groups) {
            group.hidden = group.dataset.municipality !== municipality.value;
            group.disabled = group.hidden;
        }

        barangay.disabled = municipality.value === '';
    };

    municipality.addEventListener('change', filterBarangays);
    filterBarangays();
}

const rosterOptions = document.querySelectorAll('[name="roster_setup"]');
const rosterFields = document.querySelectorAll('[data-roster-option]');
const rosterSubmit = document.querySelector('[data-roster-submit]');

if (rosterSubmit && rosterOptions.length) {
    const updateRosterFields = () => {
        const mode = document.querySelector('[name="roster_setup"]:checked').value;
        for (const section of rosterFields) {
            section.hidden = section.dataset.rosterOption !== mode;
            for (const input of section.querySelectorAll('input')) {
                input.disabled = section.hidden;
                input.required = !section.hidden && input.name === 'members_csv';
            }
        }
        rosterSubmit.textContent = mode === 'defer' ? rosterSubmit.dataset.deferLabel : rosterSubmit.dataset.importLabel;
    };
    for (const option of rosterOptions) {
        option.addEventListener('change', updateRosterFields);
    }
    updateRosterFields();
}

initAssociationEstablishment();
