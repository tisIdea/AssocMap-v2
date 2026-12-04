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
