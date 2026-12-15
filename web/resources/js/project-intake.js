const form = document.querySelector('[data-project-intake]');
const previewTextFields = ['project_name', 'production_system', 'estimated_delivery_duration'];

if (form) setUpIntake(form);

function setUpIntake(form) {
    const element = (name) => form.elements.namedItem(name);
    const association = element('association_id');
    const file = element('approval_pdf');
    const commodity = element('commodity_id');
    const preview = form.querySelector('[data-project-preview]');
    const status = form.querySelector('[data-project-preview-status]');
    const rows = form.querySelector('[data-project-input-rows]');
    const template = form.querySelector('[data-project-input-template]');
    const add = form.querySelector('[data-project-add-input]');
    let nextIndex = rows.children.length;

    function addRow(input = {}) {
        const row = template.content.firstElementChild.cloneNode(true);
        for (const child of row.querySelectorAll('[id], [name], [for]')) {
            for (const attribute of ['id', 'name', 'for']) {
                if (child.hasAttribute(attribute)) {
                    child.setAttribute(attribute, child.getAttribute(attribute).replace('__INDEX__', String(nextIndex)));
                }
            }
        }
        for (const field of row.querySelectorAll('[data-input-field]')) {
            field.value = input[field.dataset.inputField] ?? '';
        }
        row.querySelector('[data-project-remove-input]').hidden = false;
        rows.append(row);
        nextIndex += 1;
        return row;
    }

    function updateAddButton() {
        add.disabled = rows.children.length >= 50;
    }

    function fillEmptyFields(fields) {
        for (const key of previewTextFields) {
            const field = element(key);
            if (field.value) continue;
            if (fields[key]) field.value = fields[key];
        }
    }

    function selectSuggestedCommodity(suggestion) {
        if (commodity.value || !suggestion) return;
        const choice = [...commodity.options].find((option) => option.dataset.commodity === suggestion);
        if (choice) commodity.value = choice.value;
    }

    function fillEmptyInputRows(inputs) {
        if (!inputs?.length) return;
        const hasEnteredInputs = [...rows.querySelectorAll('[data-input-field]')].some((field) => field.value);
        if (hasEnteredInputs) return;

        rows.replaceChildren();
        inputs.forEach(addRow);
        updateAddButton();
    }

    function applyPreview(fields) {
        fillEmptyFields(fields);
        selectSuggestedCommodity(fields.commodity);
        fillEmptyInputRows(fields.planned_inputs);
    }

    preview.hidden = false;
    add.hidden = false;
    rows.querySelectorAll('[data-project-remove-input]').forEach((button) => { button.hidden = false; });
    updateAddButton();
    add.addEventListener('click', () => {
        addRow().querySelector('[data-input-field]').focus();
        updateAddButton();
    });
    rows.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-project-remove-input]');
        if (!remove) return;
        const row = remove.closest('[data-project-input-row]');
        const adjacent = row.nextElementSibling ?? row.previousElementSibling;
        row.remove();
        updateAddButton();
        (adjacent?.querySelector('[data-input-field]') ?? add).focus();
    });

    preview.addEventListener('click', async () => {
        const associationId = association.value;
        const selectedFile = file.files[0];
        if (!associationId || !selectedFile) {
            status.textContent = 'Select an association and a new approval PDF to preview.';
            (associationId ? file : association).focus();
            return;
        }
        const data = new FormData();
        data.set('association_id', associationId);
        data.set('approval_pdf', selectedFile);
        data.set('_token', element('_token').value);
        preview.disabled = true;
        status.textContent = 'Reading approval PDF…';
        try {
            const response = await fetch(form.dataset.previewUrl, {
                method: 'POST', body: data, headers: { Accept: 'application/json' },
            });
            if (!response.ok) throw new Error('Preview unavailable');
            const { fields } = await response.json();
            if (file.files[0] !== selectedFile || association.value !== associationId) {
                status.textContent = 'The selection changed. Preview the current approval PDF to review its values.';
                return;
            }
            applyPreview(fields);
            status.textContent = previewStatus(fields);
        } catch {
            status.textContent = 'The approval PDF could not be previewed. Check the selection or enter its details manually.';
        } finally {
            preview.disabled = false;
        }
    });
}

function previewStatus(fields) {
    const hasSuggestions = [...previewTextFields, 'commodity'].some((key) => fields[key]);
    return hasSuggestions || fields.planned_inputs?.length
        ? 'Review the suggested values and complete any missing fields. Existing entries were kept.'
        : 'No values could be extracted. Enter the details and planned inputs manually.';
}
